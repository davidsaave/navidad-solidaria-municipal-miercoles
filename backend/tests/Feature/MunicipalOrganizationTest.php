<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Campaign;
use App\Models\DeliveryPoint;
use App\Models\Sector;
use App\Models\User;
use App\Support\RoleNames;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class MunicipalOrganizationTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    private Sector $territory;

    private Sector $otherTerritory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->admin = User::factory()->create();
        $this->admin->assignRole(RoleNames::ADMINISTRATOR);
        $this->territory = Sector::query()->create(['code' => 'E32-T1', 'name' => 'Territorio sintético uno']);
        $this->otherTerritory = Sector::query()->create(['code' => 'E32-T2', 'name' => 'Territorio sintético dos']);
        $this->actingAs($this->admin);
    }

    public function test_territory_statistics_and_organization_history_protect_existing_relationships(): void
    {
        $territory = $this->postJson('/api/sectors', ['code' => 'E32-T3', 'name' => 'Territorio nuevo'])
            ->assertCreated()->json('data.id');
        $this->patchJson("/api/sectors/$territory", ['name' => 'Territorio editado'])
            ->assertOk()->assertJsonPath('data.name', 'Territorio editado');

        $organization = $this->createOrganization($territory, 'Organización sintética');
        $this->postJson('/api/organizations', $this->organizationPayload($territory, 'organización sintética'))
            ->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->patchJson("/api/organizations/$organization", $this->organizationPayload($territory, 'Nombre nuevo'))
            ->assertOk()->assertJsonPath('data.name', 'Nombre nuevo');
        $this->getJson("/api/sectors/$territory")->assertOk()->assertJsonPath('data.organizations.0.id', $organization)
            ->assertJsonPath('data.organizations_count', 1)->assertJsonPath('data.delivery_points_count', 0);
        $this->deleteJson("/api/sectors/$territory")->assertConflict();
        $this->assertSame(['name'], ActivityLog::query()->where('event', 'organization.updated')
            ->where('subject_id', $organization)->sole()->metadata['fields']);
    }

    public function test_the_selector_can_show_unscheduled_and_inactive_points_only_in_the_selected_territory(): void
    {
        $campaign = Campaign::query()->create(['name' => 'Campaña sintética', 'year' => 2026, 'status' => 'open']);
        $withoutSchedule = $this->createPoint($this->territory, 'E32-P1');
        $inactive = $this->createPoint($this->territory, 'E32-P2', false);
        $scheduled = $this->createPoint($this->territory, 'E32-P3');
        $scheduled->schedules()->create(['campaign_id' => $campaign->id, 'delivery_date' => '2026-12-01', 'starts_at' => '09:00', 'ends_at' => '11:00']);
        $uri = "/api/delivery-points?campaign_id={$campaign->id}&sector_id={$this->territory->id}";

        $this->getJson($uri)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $scheduled->id);
        $this->getJson($uri.'&include_unscheduled=1')->assertOk()->assertJsonCount(3, 'data')
            ->assertJsonFragment(['id' => $withoutSchedule->id, 'schedules' => []])
            ->assertJsonFragment(['id' => $inactive->id, 'is_active' => false]);
        $this->getJson("/api/delivery-points?campaign_id={$campaign->id}&sector_id={$this->otherTerritory->id}&include_unscheduled=1")
            ->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_membership_scopes_options_registration_search_and_duplicate_details(): void
    {
        $first = $this->createOrganization($this->territory->id, 'Junta sintética');
        $second = $this->createOrganization($this->otherTerritory->id, 'Jardín sintético', 'jardin_infantil');
        $manager = User::factory()->create();
        $manager->assignRole(RoleNames::MANAGER);
        $campaign = Campaign::query()->create(['name' => 'Campaña sintética', 'year' => 2026, 'starts_on' => '2026-12-01', 'status' => 'open']);
        $point = $this->createPoint($this->territory, 'E32-P1');
        $otherPoint = $this->createPoint($this->otherTerritory, 'E32-P2');
        foreach ([$point, $otherPoint] as $deliveryPoint) {
            $deliveryPoint->schedules()->create(['campaign_id' => $campaign->id, 'delivery_date' => '2026-12-01', 'starts_at' => '09:00', 'ends_at' => '11:00']);
        }
        $this->putJson("/api/users/{$manager->id}/organizations/$first")->assertNoContent();
        $this->putJson("/api/users/{$manager->id}/organizations/$first")->assertNoContent();
        $this->assertDatabaseCount('organization_memberships', 1);

        $payload = [
            'campaign_id' => $campaign->id, 'delivery_point_id' => $point->id, 'organization_id' => $first,
            'child' => ['first_name' => 'Niño', 'last_name' => 'Sintético', 'birth_date' => '2021-12-01', 'sector_id' => $this->territory->id, 'rut' => '12.345.678-5'],
            'guardian' => ['first_name' => 'Adulto', 'last_name' => 'Sintético', 'rut' => '11.111.111-1'],
            'relationship' => 'madre',
        ];

        $this->actingAs($manager)->getJson('/api/portal/registration-options')
            ->assertOk()->assertJsonCount(1, 'points')->assertJsonPath('points.0.id', $point->id)->assertJsonPath('organizations.0.id', $first);
        $this->getJson('/api/organizations')->assertForbidden();
        $this->postJson('/api/portal/registrations', array_replace($payload, ['organization_id' => $second]))->assertForbidden();
        $this->postJson('/api/portal/registrations', array_replace($payload, ['organization_id' => null]))->assertUnprocessable();
        $this->postJson('/api/portal/registrations', array_replace($payload, ['delivery_point_id' => $otherPoint->id]))
            ->assertUnprocessable()->assertJsonValidationErrors('delivery_point');
        $unscheduled = $this->createPoint($this->territory, 'E32-P3');
        $this->postJson('/api/portal/registrations', array_replace($payload, ['delivery_point_id' => $unscheduled->id]))
            ->assertUnprocessable()->assertJsonValidationErrors('delivery_point');
        $code = $this->postJson('/api/portal/registrations', $payload)->assertCreated()->json('data.code');

        // CR-01: la cuenta no puede quedar sin organización, así que primero se asocia la nueva.
        $this->actingAs($this->admin)->deleteJson("/api/users/{$manager->id}/organizations/$first")->assertUnprocessable();
        $this->putJson("/api/users/{$manager->id}/organizations/$second")->assertNoContent();
        $this->deleteJson("/api/users/{$manager->id}/organizations/$first")->assertNoContent();
        $this->assertDatabaseHas('campaign_registrations', ['code' => $code, 'organization_id' => $first]);
        $this->actingAs($manager)->postJson('/api/portal/registration-search', ['type' => 'code', 'value' => $code])
            ->assertOk()->assertJsonCount(0, 'data');
        $this->postJson('/api/portal/rejections/lookup', ['code' => $code])->assertNotFound();

        $payload['organization_id'] = $second;
        $payload['delivery_point_id'] = $otherPoint->id;
        $payload['child']['sector_id'] = $this->otherTerritory->id;
        // CR-05: el menor ya inscrito por otra organización genera una advertencia, sin revelar sus datos.
        $this->postJson('/api/portal/registrations', $payload)->assertConflict()
            ->assertJsonPath('code', 'DUPLICATE_JUSTIFICATION_REQUIRED')->assertJsonMissingPath('data');

        unset($payload['child']['rut']);
        $this->postJson('/api/portal/registrations', $payload)->assertConflict()
            ->assertJsonPath('code', 'DUPLICATE_JUSTIFICATION_REQUIRED');
        $this->postJson('/api/portal/registrations', $payload + ['duplicate_resolution' => 'justified', 'duplicate_justification' => 'Corta'])
            ->assertUnprocessable()->assertJsonValidationErrors('duplicate_justification');
        $this->postJson('/api/portal/registrations', $payload + ['duplicate_resolution' => 'justified', 'duplicate_justification' => 'El niño vive ahora con su abuela en otro territorio.'])
            ->assertCreated()
            ->assertJsonPath('data.validation_status', 'observed')->assertJsonPath('data.possible_duplicate', true)
            ->assertJsonMissingPath('data.matches')->assertJsonMissingPath('data.candidate_child_id');
    }

    private function createOrganization(int $territory, string $name, string $type = 'junta_vecinos'): int
    {
        return $this->postJson('/api/organizations', array_replace($this->organizationPayload($territory, $name), ['type' => $type]))
            ->assertCreated()->json('data.id');
    }

    private function organizationPayload(int $territory, string $name): array
    {
        return ['sector_id' => $territory, 'name' => $name, 'type' => 'junta_vecinos', 'is_active' => true];
    }

    private function createPoint(Sector $territory, string $code, bool $active = true): DeliveryPoint
    {
        return DeliveryPoint::query()->create(['sector_id' => $territory->id, 'code' => $code, 'name' => $code, 'is_active' => $active]);
    }
}
