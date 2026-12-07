<?php

namespace Tests\Feature;

use App\Enums\CampaignStatus;
use App\Models\Campaign;
use App\Models\DeliveryPoint;
use App\Models\Organization;
use App\Models\Sector;
use App\Models\User;
use App\Services\RutProtectionService;
use App\Support\RoleNames;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CampaignManagementTest extends TestCase
{
    use DatabaseTransactions;

    private User $administrator;

    private Campaign $campaign;

    private Sector $sector;

    private DeliveryPoint $point;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeader('Origin', 'http://localhost:5173');
        $this->seed(RolePermissionSeeder::class);
        $this->administrator = User::factory()->create();
        $this->administrator->assignRole(RoleNames::ADMINISTRATOR);
        $this->campaign = Campaign::query()->create([
            'name' => 'Campaña de prueba', 'year' => 2026, 'starts_on' => '2026-12-01', 'ends_on' => '2026-12-20',
            'status' => CampaignStatus::Open, 'created_by' => $this->administrator->id,
        ]);
        $this->sector = Sector::query()->create(['code' => 'C1-SEC', 'name' => 'Sector C1']);
        $this->point = DeliveryPoint::query()->create([
            'sector_id' => $this->sector->id, 'code' => 'C1-PT', 'name' => 'Punto C1', 'is_active' => true,
        ]);
        $this->point->schedules()->create($this->schedule($this->campaign->id));
    }

    public function test_direct_permissions_administration_route_is_retired_and_historical_grants_still_scope_queries(): void
    {
        $this->actingAs($this->administrator);
        $target = User::factory()->create();
        $reader = User::factory()->create();
        $update = "/api/users/{$target->id}/registration-permissions";
        $this->putJson($update, ['permissions' => ['campaign_registrations.create']])->assertNotFound();
        $target->givePermissionTo(['campaign_registrations.create', 'campaign_registrations.view']);
        $reader->givePermissionTo('campaign_registrations.view');

        $this->actingAs($target);
        $this->getJson('/api/portal/registration-options')->assertOk()->assertJsonPath('points.0.id', $this->point->id);
        $payload = $this->payload(['rut' => '12.345.678-5']);
        $this->register($payload)->assertForbidden();
        $code = $this->postJson('/api/portal/registrations', $payload)->assertCreated()->json('data.code');
        $this->postJson('/api/portal/registration-search', ['type' => 'code', 'value' => $code])->assertOk()->assertJsonPath('data.0.code', $code);
        $this->getJson('/api/campaign-registrations')->assertForbidden();
        $this->getJson('/api/inventory/balances')->assertForbidden();

        $this->actingAs($reader);
        $this->postJson('/api/portal/registrations', $payload)->assertForbidden();
        $this->postJson('/api/portal/registration-search', ['type' => 'code', 'value' => $code])->assertOk()->assertJsonCount(0, 'data');
        $this->putJson($update, ['permissions' => []])->assertNotFound();

        $this->actingAs($this->administrator);
        $this->getJson('/api/campaign-registrations/code/'.$code)->assertOk()->assertJsonPath('data.code', $code);
        $this->getJson('/api/portal/registration-options')->assertForbidden();
    }

    public function test_campaign_crud_status_transitions_and_operation_delete_protection(): void
    {
        $this->loginAs($this->administrator);
        $created = $this->postJson('/api/campaigns', [
            'name' => 'Campaña nueva', 'year' => 2027, 'description' => 'Descripción',
            'starts_on' => '2027-01-01', 'ends_on' => '2027-12-01',
        ])->assertCreated()->assertJsonPath('data.status', 'draft');
        $campaignId = $created->json('data.id');
        $this->getJson("/api/campaigns/{$campaignId}")->assertOk()->assertJsonPath('data.id', $campaignId);
        $this->patchJson("/api/campaigns/{$campaignId}", ['name' => 'Campaña editada'])->assertOk()->assertJsonPath('data.name', 'Campaña editada');
        $this->patchJson("/api/campaigns/{$campaignId}/status", ['status' => 'open'])->assertOk()->assertJsonPath('data.status', 'open');
        $this->patchJson("/api/campaigns/{$campaignId}/status", ['status' => 'draft'])->assertUnprocessable();
        $this->postJson('/api/campaigns', [
            'name' => 'Fechas inválidas', 'year' => 2028, 'starts_on' => '2028-12-20', 'ends_on' => '2028-12-01',
        ])->assertUnprocessable();
        $this->deleteJson("/api/campaigns/{$campaignId}")->assertNoContent();

        $this->register($this->payload());
        $this->deleteJson('/api/campaigns/'.$this->campaign->id)->assertConflict();
        $this->getJson('/api/campaigns?status=open&year=2026')->assertOk()->assertJsonPath('data.0.id', $this->campaign->id);
    }

    public function test_sector_and_delivery_point_crud_filtering_and_inactive_point_validation(): void
    {
        $this->loginAs($this->administrator);
        $sectorResponse = $this->postJson('/api/sectors', ['code' => 'SEC-API', 'name' => 'Sector API'])->assertCreated();
        $sectorId = $sectorResponse->json('data.id');
        $this->patchJson("/api/sectors/{$sectorId}", ['name' => 'Sector API actualizado'])->assertOk();
        $pointResponse = $this->postJson('/api/delivery-points', [
            'sector_id' => $sectorId, 'code' => 'PT-API', 'name' => 'Punto API', 'address' => 'Centro cívico',
            'schedule' => $this->schedule($this->campaign->id),
        ])->assertCreated();
        $pointId = $pointResponse->json('data.id');
        $this->getJson("/api/delivery-points?sector_id={$sectorId}")->assertOk()->assertJsonPath('data.0.id', $pointId);
        $this->patchJson("/api/delivery-points/{$pointId}", ['is_active' => false])->assertOk();

        $payload = $this->payload();
        $payload['delivery_point_id'] = $pointId;
        $payload['child']['sector_id'] = $sectorId;
        $this->postJson('/api/campaign-registrations', $payload)->assertUnprocessable();
        $this->assertDatabaseCount('campaign_registrations', 0);
        $this->deleteJson("/api/sectors/{$sectorId}")->assertConflict();
    }

    public function test_registration_encrypts_guardian_rut_and_returns_campaign_age_and_unique_code(): void
    {
        $this->loginAs($this->administrator);
        $firstPayload = $this->payload(['rut' => '12.345.678-5']);
        $guardianRut = $firstPayload['guardian']['rut'];
        $first = $this->register($firstPayload)
            ->assertCreated()->assertJsonPath('data.code', 'NAV-2026-000001')->assertJsonPath('data.child.age_at_campaign_reference', 6);
        $this->assertStringNotContainsString('12.345.678-5', $first->getContent());
        $childCiphertext = DB::table('children')->where('first_name', 'Camila')->value('rut_ciphertext');
        $this->assertNotSame('123456785', $childCiphertext);
        $this->assertNotNull($childCiphertext);
        $this->assertDatabaseHas('guardians', ['rut_hmac' => app(RutProtectionService::class)->lookupHash($guardianRut)]);

        $secondPayload = $this->payload(['first_name' => 'Tomás', 'rut' => null]);
        $second = $this->register($secondPayload)->assertCreated()->assertJsonPath('data.code', 'NAV-2026-000002');
        $this->getJson('/api/campaign-registrations/code/'.$second->json('data.code'))->assertOk()->assertJsonPath('data.child.age_at_campaign_reference', 6);
        $this->getJson('/api/campaign-registrations?campaign_id='.$this->campaign->id)->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_invalid_rut_age_and_missing_guardian_are_rejected_atomically(): void
    {
        $this->loginAs($this->administrator);
        $invalidRut = $this->payload(['rut' => '12.345.678-4']);
        $this->postJson('/api/campaign-registrations', $invalidRut)->assertUnprocessable();

        $tooYoung = $this->payload(['birth_date' => '2026-12-02']);
        $this->postJson('/api/campaign-registrations', $tooYoung)->assertUnprocessable();
        $tooOld = $this->payload(['birth_date' => '2015-12-01']);
        $this->postJson('/api/campaign-registrations', $tooOld)->assertUnprocessable();

        $missingGuardian = $this->payload();
        unset($missingGuardian['guardian']);
        $this->postJson('/api/campaign-registrations', $missingGuardian)->assertUnprocessable();
        $this->assertDatabaseCount('children', 0);
        $this->assertDatabaseCount('guardians', 0);
        $this->assertDatabaseCount('campaign_registrations', 0);
    }

    public function test_duplicate_review_requires_human_decision_and_preserves_both_records(): void
    {
        $this->loginAs($this->administrator);
        $this->register($this->payload(['rut' => null]))->assertCreated();
        $secondPayload = $this->payload(['rut' => null]);
        $preflight = $this->postJson('/api/children/possible-duplicates', $secondPayload['child'])->assertOk();
        $candidateId = $preflight->json('data.0.id');
        $this->assertNotEmpty($candidateId);
        $this->postJson('/api/campaign-registrations', $secondPayload)->assertConflict()->assertJsonPath('code', 'DUPLICATE_REVIEW_REQUIRED');
        $secondPayload['duplicate_resolution'] = 'new_record';
        $secondPayload['duplicate_candidates_reviewed'] = [$candidateId];
        $this->register($secondPayload)->assertCreated();

        $this->assertDatabaseCount('children', 2);
        $this->assertDatabaseCount('campaign_registrations', 2);
        $this->assertDatabaseMissing('children', ['id' => $candidateId, 'duplicate_review_status' => 'pendiente']);
        $review = $this->getJson('/api/municipal-reviews?status=matches')->assertOk()->json('data.0.id');
        $match = $this->getJson('/api/municipal-reviews/'.$review)->assertOk()->json('data.matches.0.id');
        $this->postJson('/api/municipal-reviews/'.$review.'/decisions', [
            'decision' => 'distinct', 'match_id' => $match, 'reason' => 'Identidades distintas verificadas',
        ])->assertOk()->assertJsonPath('data.matches.0.resolution', 'distinct');
        $this->assertDatabaseHas('children', ['id' => $candidateId]);
        $this->assertDatabaseHas('activity_logs', ['event' => 'child.duplicate_reviewed', 'actor_user_id' => $this->administrator->id]);
    }

    public function test_using_existing_child_in_a_new_campaign_preserves_existing_guardian_link(): void
    {
        $this->loginAs($this->administrator);
        $first = $this->register($this->payload(['rut' => null]))->assertCreated();
        $childId = $first->json('data.child.id');
        $previousGuardianId = DB::table('child_guardians')->where('child_id', $childId)->value('guardian_id');
        $newCampaign = Campaign::query()->create([
            'name' => 'Segunda campaña', 'year' => 2027, 'starts_on' => '2027-12-01', 'ends_on' => '2027-12-20',
            'status' => CampaignStatus::Open, 'created_by' => $this->administrator->id,
        ]);
        $secondPayload = $this->payload(['rut' => null]);
        $this->point->schedules()->create($this->schedule($newCampaign->id, '2027-12-15'));
        $secondPayload['campaign_id'] = $newCampaign->id;
        $secondPayload['duplicate_resolution'] = 'use_existing';
        $secondPayload['canonical_child_id'] = $childId;

        $this->register($secondPayload)->assertCreated()->assertJsonPath('data.child.id', $childId);

        $links = DB::table('child_guardians')->where('child_id', $childId)->orderBy('id')->get();
        $this->assertCount(2, $links);
        $this->assertSame((int) $previousGuardianId, (int) $links[0]->guardian_id);
        $this->assertNull($links[0]->ended_at);
        $this->assertFalse((bool) $links[0]->is_primary);
        $this->assertNull($links[1]->ended_at);
        $this->assertSame(2, Campaign::query()->whereHas('registrations', fn ($query) => $query->where('child_id', $childId))->count());
    }

    public function test_existing_child_cannot_be_registered_twice_in_the_same_campaign(): void
    {
        $this->loginAs($this->administrator);
        $first = $this->register($this->payload(['rut' => null]))->assertCreated();
        $secondPayload = $this->payload(['rut' => null]);
        $secondPayload['duplicate_resolution'] = 'use_existing';
        $secondPayload['canonical_child_id'] = $first->json('data.child.id');

        $this->register($secondPayload)->assertUnprocessable();

        $this->assertDatabaseCount('campaign_registrations', 1);
        $this->assertDatabaseCount('children', 1);
        $this->assertDatabaseCount('guardians', 1);
        $this->assertDatabaseCount('child_guardians', 1);
    }

    public function test_manager_can_read_registration_options_and_register_but_cannot_manage_configuration(): void
    {
        $manager = User::factory()->create();
        $manager->assignRole(RoleNames::MANAGER);
        $organization = Organization::query()->create(['name' => 'Organización sintética', 'type' => 'junta_vecinos', 'sector_id' => $this->sector->id]);
        $organization->memberships()->create(['user_id' => $manager->id, 'granted_by' => $this->administrator->id, 'granted_at' => now()]);
        $this->loginAs($manager);

        foreach (['campaigns', 'sectors', 'delivery-points'] as $resource) {
            $this->getJson("/api/{$resource}")->assertForbidden();
        }
        foreach ($this->configurationWrites() as [$method, $uri]) {
            $this->json($method, $uri)->assertForbidden();
        }
        $this->getJson('/api/portal/registration-options')->assertOk()->assertJsonPath('points.0.id', $this->point->id);
        $code = $this->postJson('/api/portal/registrations', $this->payload() + ['organization_id' => $organization->id])->assertCreated()->json('data.code');
        $this->postJson('/api/portal/registration-search', ['type' => 'code', 'value' => $code])
            ->assertOk()->assertJsonPath('data.0.code', $code);
        $this->getJson('/api/campaign-registrations')->assertForbidden();
    }

    #[DataProvider('configurationRoles')]
    public function test_configuration_role_can_manage_all_resources_and_register(string $role): void
    {
        $actor = User::factory()->create();
        $actor->assignRole($role);
        $this->loginAs($actor);

        $campaignId = $this->postJson('/api/campaigns', [
            'name' => 'Campaña operativa', 'year' => 2029, 'starts_on' => '2029-12-01', 'ends_on' => '2029-12-20',
            'id' => $this->campaign->id, 'created_by' => $this->administrator->id, 'status' => 'archived',
        ])->assertCreated()->assertJsonPath('data.created_by', $actor->id)->assertJsonPath('data.status', 'draft')->json('data.id');
        $this->assertNotEquals($this->campaign->id, $campaignId);
        $this->getJson('/api/campaigns?year=2029')->assertOk()->assertJsonPath('data.0.id', $campaignId);
        $this->getJson("/api/campaigns/{$campaignId}")->assertOk()->assertJsonPath('data.id', $campaignId);
        $this->patchJson("/api/campaigns/{$campaignId}", [
            'name' => 'Campaña actualizada', 'created_by' => $this->administrator->id, 'status' => 'archived',
        ])->assertOk()->assertJsonPath('data.name', 'Campaña actualizada')
            ->assertJsonPath('data.created_by', $actor->id)->assertJsonPath('data.status', 'draft');
        $this->patchJson("/api/campaigns/{$campaignId}/status", ['status' => 'open'])->assertOk()->assertJsonPath('data.status', 'open');
        $this->deleteJson("/api/campaigns/{$campaignId}")->assertNoContent();

        $sectorId = $this->postJson('/api/sectors', [
            'code' => 'C11-SEC', 'name' => 'Sector operativo', 'id' => $this->sector->id,
        ])->assertCreated()->json('data.id');
        $this->assertNotEquals($this->sector->id, $sectorId);
        $this->getJson('/api/sectors?search=C11-SEC')->assertOk()->assertJsonPath('data.0.id', $sectorId);
        $this->getJson("/api/sectors/{$sectorId}")->assertOk()->assertJsonPath('data.id', $sectorId);
        $this->patchJson("/api/sectors/{$sectorId}", ['name' => 'Sector actualizado', 'id' => $this->sector->id])
            ->assertOk()->assertJsonPath('data.id', $sectorId)->assertJsonPath('data.name', 'Sector actualizado');

        $pointId = $this->postJson('/api/delivery-points', [
            'sector_id' => $sectorId, 'code' => 'C11-PT', 'name' => 'Punto operativo', 'id' => $this->point->id,
            'schedule' => $this->schedule($this->campaign->id),
        ])->assertCreated()->json('data.id');
        $this->assertNotEquals($this->point->id, $pointId);
        $this->getJson("/api/delivery-points?sector_id={$sectorId}")->assertOk()->assertJsonPath('data.0.id', $pointId);
        $this->getJson("/api/delivery-points/{$pointId}")->assertOk()->assertJsonPath('data.id', $pointId);
        $this->patchJson("/api/delivery-points/{$pointId}", ['name' => 'Punto actualizado', 'id' => $this->point->id])
            ->assertOk()->assertJsonPath('data.id', $pointId)->assertJsonPath('data.name', 'Punto actualizado');
        $this->deleteJson("/api/delivery-points/{$pointId}")->assertConflict();
        $this->deleteJson("/api/sectors/{$sectorId}")->assertConflict();

        $this->assertRegistrationCanBeCreatedAndRead($this->payload());
    }

    public function test_coordinator_can_register_in_a_campaign_and_delivery_point_they_configured(): void
    {
        $coordinator = User::factory()->create();
        $coordinator->assignRole(RoleNames::COORDINATOR);
        $this->loginAs($coordinator);

        $campaignId = $this->postJson('/api/campaigns', [
            'name' => 'Operativo del coordinador',
            'year' => 2027,
            'starts_on' => '2027-12-01',
            'ends_on' => '2027-12-20',
        ])->assertCreated()->assertJsonPath('data.status', 'draft')->json('data.id');
        $sectorId = $this->postJson('/api/sectors', [
            'code' => 'COORD-SEC', 'name' => 'Sector del coordinador',
        ])->assertCreated()->json('data.id');
        $pointId = $this->postJson('/api/delivery-points', [
            'sector_id' => $sectorId, 'code' => 'COORD-PT', 'name' => 'Punto del coordinador',
            'schedule' => $this->schedule($campaignId, '2027-12-15'),
        ])->assertCreated()->json('data.id');

        $payload = array_replace($this->payload(['sector_id' => $sectorId]), [
            'campaign_id' => $campaignId, 'delivery_point_id' => $pointId,
        ]);
        $payload['guardian']['rut'] = '11111111-1';
        $this->register($payload)->assertUnprocessable()->assertJsonValidationErrors('campaign');
        $this->assertDatabaseCount('children', 0);
        $this->assertDatabaseCount('guardians', 0);
        $this->assertDatabaseCount('campaign_registrations', 0);

        $campaignUri = "/api/campaigns/{$campaignId}";
        $this->patchJson("{$campaignUri}/status", ['status' => 'open'])->assertOk()->assertJsonPath('data.status', 'open');
        $registrationId = $this->register($payload)->assertCreated()
            ->assertJsonPath('data.code', 'NAV-2027-000001')
            ->assertJsonPath('data.campaign.id', $campaignId)
            ->assertJsonPath('data.delivery_point.id', $pointId)
            ->json('data.id');
        $filters = http_build_query(['campaign_id' => $campaignId, 'sector_id' => $sectorId, 'delivery_point_id' => $pointId]);
        $this->getJson('/api/campaign-registrations?'.$filters)->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $registrationId);
        $this->assertDatabaseHas('activity_logs', [
            'event' => 'campaign_registration.created', 'actor_user_id' => $coordinator->id,
        ]);

        $this->deleteJson($campaignUri)->assertConflict();
        $this->deleteJson("/api/delivery-points/{$pointId}")->assertConflict();
        $this->deleteJson("/api/sectors/{$sectorId}")->assertConflict();
        $this->patchJson("{$campaignUri}/status", ['status' => 'closed'])->assertOk()->assertJsonPath('data.status', 'closed');
        $payload['child']['first_name'] = 'Gabriela';
        $payload['guardian']['rut'] = '22222222-2';
        $this->register($payload)->assertUnprocessable()->assertJsonValidationErrors('campaign');
        $this->assertDatabaseCount('children', 1);
        $this->assertDatabaseCount('guardians', 1);
        $this->assertDatabaseCount('campaign_registrations', 1);
    }

    public static function configurationRoles(): array
    {
        return [
            'Administrador' => [RoleNames::ADMINISTRATOR],
            'Coordinador' => [RoleNames::COORDINATOR],
        ];
    }

    #[DataProvider('blockedActors')]
    public function test_blocked_actor_cannot_access_module_routes(string $actor, int $status): void
    {
        // Use an existing registration so the detail routes exercise authorization.
        $this->loginAs($this->administrator);
        $registration = $this->register($this->payload())->assertCreated()->json('data');
        $this->postJson('/api/logout')->assertNoContent();
        $this->defaultCookies = [];
        auth()->forgetGuards();

        if ($actor !== 'guest') {
            $user = User::factory()->create();
            $user->assignRole($actor === 'inactive' ? RoleNames::ADMINISTRATOR : RoleNames::DELIVERER);
            $this->loginAs($user);
            if ($actor === 'inactive') {
                $this->getJson('/api/campaigns')->assertOk();
                $user->forceFill(['is_active' => false])->save();
                auth()->forgetGuards();
                $this->getJson('/api/campaigns')->assertUnauthorized()->assertJsonPath('message', 'No autorizado.');
            }
        }

        foreach ([
            ['GET', '/api/campaigns'], ['GET', '/api/campaigns/'.$this->campaign->id],
            ['GET', '/api/sectors'], ['GET', '/api/sectors/'.$this->sector->id],
            ['GET', '/api/delivery-points'], ['GET', '/api/delivery-points/'.$this->point->id],
            ['GET', '/api/campaign-registrations'], ['GET', '/api/campaign-registrations/'.$registration['id']],
            ['GET', '/api/campaign-registrations/code/'.$registration['code']],
            ['POST', '/api/campaign-registrations'], ...$this->configurationWrites(),
        ] as [$method, $uri]) {
            $this->json($method, $uri)->assertStatus($status);
        }
    }

    public static function blockedActors(): array
    {
        return [
            'sin sesión' => ['guest', 401],
            'sesión de administrador desactivado' => ['inactive', 401],
            'Entregador' => ['deliverer', 403],
        ];
    }

    public function test_backend_rejects_invalid_identifiers_and_cross_sector_registration(): void
    {
        $this->loginAs($this->administrator);

        $this->postJson('/api/campaigns', ['name' => 'Año repetido', 'year' => $this->campaign->year])
            ->assertUnprocessable()->assertJsonValidationErrors('year');
        $this->postJson('/api/sectors', ['name' => 'Otro sector', 'code' => $this->sector->code])
            ->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->postJson('/api/delivery-points', ['name' => 'Otro punto', 'code' => 'C11-INVALID', 'sector_id' => -1])
            ->assertUnprocessable()->assertJsonValidationErrors('sector_id');

        $otherSector = Sector::query()->create(['code' => 'C11-OTHER', 'name' => 'Otro sector']);
        $this->register($this->payload(['sector_id' => $otherSector->id]))->assertUnprocessable();
        $this->register(array_replace($this->payload(), ['campaign_id' => -1, 'delivery_point_id' => -1]))
            ->assertUnprocessable()->assertJsonValidationErrors(['campaign_id', 'delivery_point_id']);
        $this->assertDatabaseCount('campaign_registrations', 0);
        $this->assertDatabaseCount('children', 0);
        $this->assertDatabaseCount('guardians', 0);

        foreach (['campaigns', 'sectors', 'delivery-points'] as $resource) {
            $this->getJson("/api/{$resource}/0")->assertNotFound();
            $this->patchJson("/api/{$resource}/0", ['name' => 'Sin destino'])->assertNotFound();
            $this->deleteJson("/api/{$resource}/0")->assertNotFound();
        }
        $this->getJson('/api/campaign-registrations/0')->assertNotFound();
        $this->getJson('/api/campaign-registrations/code/NAV-NO-EXISTE')->assertNotFound();
    }

    public function test_registration_ignores_client_controlled_internal_fields_and_rejects_unreviewed_child(): void
    {
        $this->loginAs($this->administrator);
        $payload = $this->payload(['id' => 0, 'duplicate_review_status' => 'duplicado']);
        $payload += ['id' => 0, 'status' => 'entregado', 'code' => 'C11-FORZADO', 'registered_at' => '2000-01-01'];
        $registration = $this->register($payload)->assertCreated()
            ->assertJsonPath('data.status', 'registrado')->assertJsonPath('data.code', 'NAV-2026-000001')->json('data');
        $this->assertGreaterThan(0, $registration['id']);
        $this->assertGreaterThan(0, $registration['child']['id']);
        $this->assertNotSame('duplicado', $registration['child']['duplicate_review_status']);
        $this->assertNotSame('2000-01-01', substr($registration['registered_at'], 0, 10));

        $duplicate = $this->payload();
        $duplicate['duplicate_resolution'] = 'use_existing';
        $duplicate['canonical_child_id'] = 0;
        $this->register($duplicate)->assertUnprocessable();
        $duplicate['duplicate_resolution'] = 'new_record';
        $duplicate['duplicate_candidates_reviewed'] = [0];
        $this->register($duplicate)->assertUnprocessable();
        $this->assertDatabaseCount('campaign_registrations', 1);
        $this->assertDatabaseCount('children', 1);
        $this->assertDatabaseCount('guardians', 1);
    }

    private function configurationWrites(): array
    {
        return [
            ['POST', '/api/campaigns'], ['PATCH', '/api/campaigns/'.$this->campaign->id],
            ['PATCH', '/api/campaigns/'.$this->campaign->id.'/status'], ['DELETE', '/api/campaigns/'.$this->campaign->id],
            ['POST', '/api/sectors'], ['PATCH', '/api/sectors/'.$this->sector->id], ['DELETE', '/api/sectors/'.$this->sector->id],
            ['POST', '/api/delivery-points'], ['PATCH', '/api/delivery-points/'.$this->point->id], ['DELETE', '/api/delivery-points/'.$this->point->id],
        ];
    }

    private function assertRegistrationCanBeCreatedAndRead(array $payload): void
    {
        $registration = $this->register($payload)->assertCreated()->json('data');
        $this->getJson('/api/campaign-registrations?campaign_id='.$payload['campaign_id'])
            ->assertOk()->assertJsonPath('data.0.id', $registration['id']);
        $this->getJson('/api/campaign-registrations/'.$registration['id'])->assertOk()->assertJsonPath('data.id', $registration['id']);
        $this->getJson('/api/campaign-registrations/code/'.$registration['code'])->assertOk()->assertJsonPath('data.id', $registration['id']);
    }

    private function register(array $payload)
    {
        return $this->postJson('/api/campaign-registrations', $payload);
    }

    public function test_schedule_validates_campaign_period_and_warns_about_pending_registrations(): void
    {
        $this->loginAs($this->administrator);
        $url = "/api/delivery-points/{$this->point->id}";
        $invalid = $this->schedule($this->campaign->id, '2026-12-25');
        $this->patchJson($url, ['schedule' => $invalid])->assertUnprocessable()->assertJsonValidationErrors('schedule.delivery_date');
        $invalid = array_replace($this->schedule($this->campaign->id), ['ends_at' => '09:00']);
        $this->patchJson($url, ['schedule' => $invalid])->assertUnprocessable()->assertJsonValidationErrors('schedule.ends_at');
        $this->register($this->payload())->assertCreated()->assertJsonPath('data.pickup.schedule.timezone', 'America/Santiago');
        $this->getJson($url.'/campaigns/'.$this->campaign->id.'/schedule-impact')->assertOk()->assertJsonPath('data.pending_count', 1);
        $legacyPoint = DeliveryPoint::query()->create(['sector_id' => $this->sector->id, 'code' => 'E13-HIST', 'name' => 'Punto histórico']);
        $this->register(array_replace($this->payload(['first_name' => 'Otro', 'last_name' => 'Beneficiario']), ['delivery_point_id' => $legacyPoint->id]))
            ->assertUnprocessable()->assertJsonValidationErrors('delivery_point');
        $changed = $this->schedule($this->campaign->id, '2026-12-16');
        $this->patchJson($url, ['schedule' => $changed])->assertUnprocessable();
        $this->patchJson($url, ['schedule' => $changed + ['confirmed_pending_count' => 1]])->assertOk()
            ->assertJsonPath('data.schedules.0.delivery_date', '2026-12-16');
        $this->assertDatabaseHas('activity_logs', ['event' => 'delivery_point.schedule_changed', 'subject_id' => $this->point->id]);
        $this->patchJson('/api/campaigns/'.$this->campaign->id, ['starts_on' => '2026-12-17'])->assertUnprocessable();
    }

    private function schedule(int $campaign, string $date = '2026-12-15'): array
    {
        return ['campaign_id' => $campaign, 'delivery_date' => $date, 'starts_at' => '10:00', 'ends_at' => '16:00'];
    }

    private function payload(array $child = []): array
    {
        $childData = array_merge([
            'first_name' => 'Camila', 'last_name' => 'Rojas', 'second_last_name' => 'Díaz',
            'birth_date' => '2020-01-01', 'rut' => null, 'sex' => 'F', 'address' => 'Calle de prueba 12',
            'sector_id' => $this->sector->id, 'observations' => 'Observación privada de prueba',
        ], $child);

        return [
            'campaign_id' => $this->campaign->id,
            'delivery_point_id' => $this->point->id,
            'child' => $childData,
            'guardian' => [
                'first_name' => 'María', 'last_name' => 'Rojas', 'rut' => $this->validRut(),
                'phone' => '+56912345678', 'email' => 'guardian@example.test',
            ],
            'relationship' => 'madre', 'is_primary' => true, 'authorized_to_collect' => true,
        ];
    }

    private function loginAs(User $user): void
    {
        $user->forceFill(['password' => 'TestPassword123'])->save();
        $response = $this->postJson('/api/login', ['email' => $user->email, 'password' => 'TestPassword123'])->assertOk();
        $cookie = $response->getCookie(config('session.cookie'), false);
        $this->assertNotNull($cookie);
        $this->withCookie($cookie->getName(), $cookie->getValue());
    }

    private function validRut(): string
    {
        $number = (string) random_int(10_000_000, 99_999_999);
        $sum = 0;
        $factor = 2;
        foreach (array_reverse(str_split($number)) as $digit) {
            $sum += (int) $digit * $factor;
            $factor = $factor === 7 ? 2 : $factor + 1;
        }
        $checkDigit = 11 - ($sum % 11);
        $verifier = match ($checkDigit) {
            11 => '0',
            10 => 'K',
            default => (string) $checkDigit,
        };

        return $number.'-'.$verifier;
    }
}
