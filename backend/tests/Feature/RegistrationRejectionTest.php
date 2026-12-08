<?php

namespace Tests\Feature;

use App\Enums\CampaignStatus;
use App\Enums\RegistrationStatus;
use App\Models\Campaign;
use App\Models\CampaignRegistration;
use App\Models\Child;
use App\Models\DeliveryPoint;
use App\Models\InventoryBalance;
use App\Models\RegistrationRejectionRequest;
use App\Models\Sector;
use App\Models\Toy;
use App\Models\ToyCategory;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\RegistrationRejectionService;
use App\Support\PermissionCatalog;
use App\Support\RoleNames;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RegistrationRejectionTest extends TestCase
{
    use DatabaseTransactions;

    private User $owner;

    private User $reviewer;

    private Campaign $campaign;

    private DeliveryPoint $point;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeader('Origin', 'http://localhost:5173');
        $this->seed(RolePermissionSeeder::class);
        $this->owner = User::factory()->create();
        $this->owner->givePermissionTo(PermissionCatalog::REQUEST_REJECTION);
        $this->reviewer = User::factory()->create();
        $this->reviewer->assignRole(RoleNames::ADMINISTRATOR);

        $sector = Sector::query()->create(['code' => 'D54', 'name' => 'Sector de prueba D54']);
        $this->point = DeliveryPoint::query()->create(['code' => 'D54', 'name' => 'Punto de prueba D54', 'sector_id' => $sector->id, 'is_active' => true]);
        $this->campaign = Campaign::query()->create(['name' => 'Campaña D54', 'year' => 2026, 'starts_on' => '2026-11-26', 'status' => CampaignStatus::Open]);
    }

    public function test_owner_can_request_and_track_and_administrator_can_approve_without_touching_registration_or_stock(): void
    {
        $registration = $this->registration(1);
        $other = $this->registration(2, $this->reviewer);
        $this->actingAs($this->owner);
        $this->postJson('/api/portal/rejections/lookup', ['code' => $other->code])->assertNotFound();
        $this->postJson('/api/portal/rejections', ['code' => $registration->code, 'reason' => ' '])->assertUnprocessable();
        $this->postJson('/api/portal/rejections/lookup', ['code' => $registration->code])->assertOk()
            ->assertExactJson(['data' => ['code' => $registration->code, 'campaign' => $this->campaign->name]]);
        $this->getJson('/api/campaign-registrations')->assertForbidden();
        $this->postJson('/api/portal/registration-search', ['type' => 'code', 'value' => $registration->code])->assertForbidden();
        $this->getJson('/api/registration-rejections')->assertForbidden();

        $original = $registration->refresh()->getRawOriginal();
        $balanceCount = DB::table('inventory_balances')->count();
        $movementCount = DB::table('inventory_movements')->count();
        $this->submit($registration)->assertCreated()->assertJsonPath('data.status', 'pendiente')->assertJsonMissingPath('data.reason');
        $request = RegistrationRejectionRequest::query()->where('campaign_registration_id', $registration->id)->sole();
        $this->assertNotSame('Motivo sintético D54', $request->getRawOriginal('reason'));
        $this->submit($registration)->assertConflict();

        try {
            DB::transaction(fn () => RegistrationRejectionRequest::query()->create([
                'campaign_registration_id' => $registration->id, 'requester_id' => $this->owner->id,
                'reason' => 'Segundo motivo', 'requested_at' => now(),
            ]));
            $this->fail('El índice debe rechazar el segundo pendiente.');
        } catch (QueryException $error) {
            $this->assertSame('23505', (string) $error->getCode());
        }

        $this->actingAs($this->reviewer);
        $this->getJson('/api/registration-rejections')->assertOk()->assertJsonPath('data.0.reason', 'Motivo sintético D54');
        $this->postJson("/api/registration-rejections/{$request->id}/decision", ['decision' => 'aprobada', 'justification' => ''])->assertUnprocessable();
        $this->resolve($request, 'aprobada')->assertOk()->assertJsonPath('data.status', 'aprobada');
        $this->resolve($request, 'denegada')->assertConflict();
        $this->getJson('/api/registration-rejections?view=history')->assertOk()->assertJsonPath('data.0.reviewer', $this->reviewer->name);
        $this->assertSame($original, $registration->fresh()->getRawOriginal());
        $this->assertDatabaseCount('inventory_balances', $balanceCount);
        $this->assertDatabaseCount('inventory_movements', $movementCount);
        $this->assertDatabaseHas('activity_logs', ['actor_user_id' => $this->owner->id, 'event' => 'registration_rejection.requested', 'subject_id' => $request->id]);
        $this->assertDatabaseHas('activity_logs', ['actor_user_id' => $this->reviewer->id, 'event' => 'registration_rejection.approved', 'subject_id' => $request->id]);
        $this->assertStringNotContainsString('Motivo sintético D54', json_encode(DB::table('activity_logs')->where('event', 'registration_rejection.requested')->pluck('metadata')));

        $this->actingAs($this->owner);
        $this->getJson('/api/portal/rejections')->assertOk()->assertJsonPath('data.0.status', 'aprobada')->assertJsonMissingPath('data.0.justification');
        $this->owner->givePermissionTo('campaign_registrations.view');
        $this->actingAs($this->owner->fresh());
        $this->postJson('/api/portal/registration-search', ['type' => 'code', 'value' => $registration->code])
            ->assertOk()->assertJsonPath('data.0.rejection_status', 'aprobada');
        foreach ([
            fn () => DB::table('registration_rejection_requests')->where('id', $request->id)->update(['status' => 'denegada']),
            fn () => DB::table('registration_rejection_requests')->where('id', $request->id)->delete(),
        ] as $mutation) {
            try {
                DB::transaction($mutation);
                $this->fail('El historial debe conservarse.');
            } catch (QueryException $error) {
                $this->assertSame('23514', (string) $error->getCode());
            }
        }
    }

    public function test_post_assignment_approval_is_blocked_and_only_another_eligible_administrator_can_decide(): void
    {
        $registration = $this->registration(1);
        $delivered = $this->registration(2, status: RegistrationStatus::Delivered);
        $cancelled = $this->registration(3, status: RegistrationStatus::Cancelled);
        $own = $this->registration(4, $this->reviewer);
        $this->actingAs($this->owner);
        $this->submit($delivered)->assertConflict();
        $this->submit($cancelled)->assertConflict();
        $this->submit($registration)->assertCreated();

        $toy = Toy::query()->create(['sku' => 'D54', 'name' => 'Juguete D54', 'toy_category_id' => ToyCategory::query()->create(['name' => 'D54'])->id]);
        $balance = InventoryBalance::query()->create(['toy_id' => $toy->id, 'delivery_point_id' => $this->point->id, 'on_hand_quantity' => 3, 'reserved_quantity' => 0]);
        app(InventoryService::class)->reserve($this->reviewer, $registration, $toy);
        $this->submit($registration)->assertConflict();
        $inventory = $balance->refresh()->getRawOriginal();
        $request = RegistrationRejectionRequest::query()->where('campaign_registration_id', $registration->id)->sole();
        $this->actingAs($this->reviewer);
        $this->resolve($request, 'aprobada')->assertConflict();
        $this->resolve($request, 'denegada')->assertOk()->assertJsonPath('data.status', 'denegada');
        $this->assertSame($inventory, $balance->refresh()->getRawOriginal());
        $this->assertSame(RegistrationStatus::ToyAssigned, $registration->fresh()->status);
        $this->submit($own)->assertForbidden();
        app(RegistrationRejectionService::class)->submit($this->reviewer, $own->code, 'Solicitud histórica de prueba.');
        $ownRequest = RegistrationRejectionRequest::query()->where('campaign_registration_id', $own->id)->sole();
        $this->resolve($ownRequest, 'denegada')->assertForbidden();

        // CR-03: revisar depende del permiso, no del nombre del rol.
        $other = User::factory()->create();
        $other->givePermissionTo('campaign_registrations.view');
        $this->actingAs($other);
        $this->getJson('/api/registration-rejections')->assertForbidden();
        $this->resolve($ownRequest, 'aprobada')->assertForbidden();
        $other->givePermissionTo(PermissionCatalog::REVIEW_REJECTION);
        $this->actingAs($other->fresh());
        $this->getJson('/api/registration-rejections')->assertOk();
        $this->owner->revokePermissionTo(PermissionCatalog::REQUEST_REJECTION);
        $this->actingAs($this->owner->fresh());
        $this->getJson('/api/portal/rejections')->assertForbidden();
    }

    public function test_manager_role_can_request_rejection_without_direct_permissions(): void
    {
        $manager = User::factory()->create();
        $manager->assignRole(RoleNames::MANAGER);
        $this->assertFalse($manager->getAllPermissions()->contains('name', PermissionCatalog::REQUEST_REJECTION));
        $registration = $this->registration(1, $manager);

        $this->actingAs($manager);
        $this->postJson('/api/portal/rejections/lookup', ['code' => $registration->code])->assertOk();
        $this->submit($registration)->assertCreated()->assertJsonPath('data.status', 'pendiente');
        $this->getJson('/api/portal/rejections')->assertOk()->assertJsonPath('data.0.code', $registration->code);

        $manager->forceFill(['is_active' => false])->save();
        $this->actingAs($manager->fresh());
        $this->submit($this->registration(2, $manager))->assertUnauthorized();
    }

    private function registration(int $sequence, ?User $owner = null, RegistrationStatus $status = RegistrationStatus::Registered): CampaignRegistration
    {
        $owner ??= $this->owner;
        $child = Child::query()->create(['first_name' => 'Niña', 'last_name' => 'Prueba D54', 'birth_date' => '2020-01-01',
            'created_by' => $owner->id, 'sector_id' => $this->point->sector_id]);
        $cancellation = $status === RegistrationStatus::Cancelled ? ['cancelled_at' => now(), 'cancellation_reason' => 'Prueba sintética'] : [];

        return CampaignRegistration::query()->create([
            'campaign_id' => $this->campaign->id, 'child_id' => $child->id, 'delivery_point_id' => $this->point->id,
            'sequence_number' => $sequence, 'code' => "NAV-2026-D54-{$sequence}", 'status' => $status,
            'created_by' => $owner->id, 'registered_at' => now(),
        ] + $cancellation);
    }

    private function submit(CampaignRegistration $registration)
    {
        return $this->postJson('/api/portal/rejections', ['code' => $registration->code, 'reason' => 'Motivo sintético D54']);
    }

    private function resolve(RegistrationRejectionRequest $request, string $decision)
    {
        return $this->postJson("/api/registration-rejections/{$request->id}/decision", [
            'decision' => $decision, 'justification' => 'Decisión sintética D54',
        ]);
    }
}
