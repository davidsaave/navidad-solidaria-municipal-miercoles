<?php

namespace Tests\Feature;

use App\Enums\CampaignStatus;
use App\Enums\DeliveryStatus;
use App\Enums\InventoryMovementType;
use App\Enums\RegistrationStatus;
use App\Models\Campaign;
use App\Models\CampaignCodeCounter;
use App\Models\CampaignRegistration;
use App\Models\Child;
use App\Models\DeliveryPoint;
use App\Models\Guardian;
use App\Models\InventoryBalance;
use App\Models\Organization;
use App\Models\Sector;
use App\Models\Toy;
use App\Models\ToyCategory;
use App\Models\User;
use App\Services\ChildGuardianService;
use App\Services\DeliveryAuthorizationService;
use App\Services\DeliveryEvidenceService;
use App\Services\DeliveryService;
use App\Services\GuardianRegistrationService;
use App\Services\InventoryService;
use App\Support\PickupQr;
use App\Support\RoleNames;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DeliveryWorkflowIntegrationTest extends TestCase
{
    use DatabaseTransactions;

    private User $administrator;

    private User $coordinator;

    private CampaignRegistration $registration;

    private Guardian $guardian;

    private InventoryBalance $balance;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeader('Origin', 'http://localhost:5173');
        Storage::fake('local');
        $this->seed(RolePermissionSeeder::class);

        $this->administrator = User::factory()->create();
        $this->administrator->assignRole(RoleNames::ADMINISTRATOR);
        $this->coordinator = User::factory()->create();
        $this->coordinator->assignRole(RoleNames::COORDINATOR);

        $sector = Sector::query()->create(['code' => 'SEC-DEL', 'name' => 'Sector Delivery']);
        $point = DeliveryPoint::query()->create(['sector_id' => $sector->id, 'code' => 'PT-DEL', 'name' => 'Punto Delivery']);
        $campaign = Campaign::query()->create([
            'name' => 'Campaña test', 'year' => 2026, 'status' => CampaignStatus::Open, 'starts_on' => '2026-12-01',
        ]);
        $point->schedules()->create(['campaign_id' => $campaign->id, 'delivery_date' => '2026-12-15', 'starts_at' => '10:00', 'ends_at' => '16:00']);
        $child = Child::query()->create([
            'first_name' => 'Ana', 'last_name' => 'Pérez', 'birth_date' => '2020-01-01',
            'status' => 'active', 'duplicate_review_status' => 'no_aplica', 'created_by' => $this->administrator->id,
        ]);
        $this->registration = CampaignRegistration::query()->create([
            'campaign_id' => $campaign->id, 'child_id' => $child->id, 'delivery_point_id' => $point->id,
            'sequence_number' => 1, 'code' => 'NAV-2026-000001', 'status' => RegistrationStatus::Registered,
            'registered_at' => now(), 'created_by' => $this->administrator->id,
        ]);
        $this->guardian = app(GuardianRegistrationService::class)->create($this->administrator, [
            'first_name' => 'María', 'last_name' => 'Pérez', 'rut' => '12.345.678-5',
        ]);
        app(ChildGuardianService::class)->link($this->administrator, $child, $this->guardian, [
            'relationship' => 'madre', 'authorized_to_collect' => true,
        ]);
        $category = ToyCategory::query()->create(['name' => 'Juguetes test']);
        $toy = Toy::query()->create(['toy_category_id' => $category->id, 'sku' => 'SKU-DEL', 'name' => 'Juguete']);
        $this->balance = InventoryBalance::query()->create([
            'toy_id' => $toy->id, 'delivery_point_id' => $point->id, 'on_hand_quantity' => 2, 'reserved_quantity' => 0,
        ]);
        app(InventoryService::class)->reserve($this->administrator, $this->registration, $toy, 1);
    }

    public function test_e1_runs_from_central_stock_through_registration_to_delivery_with_photo(): void
    {
        $point = $this->registration->deliveryPoint;
        $this->loginAs($this->administrator);
        $toy = $this->postJson('/api/toys', ['name' => 'Juguete E1', 'sku' => 'E1-FLOW', 'quantity' => 3])
            ->assertCreated()->json('data.id');
        $this->assertDatabaseHas('inventory_balances', ['toy_id' => $toy, 'delivery_point_id' => null, 'on_hand_quantity' => 3]);
        $this->postJson("/api/toys/$toy/distributions", ['delivery_point_id' => $point->id, 'quantity' => 2])->assertNoContent();
        $this->getJson('/api/reports/inventory')
            ->assertOk()->assertJsonFragment(['point' => 'Bodega central']);
        $this->getJson('/api/dashboard?campaign_id='.$this->registration->campaign_id)
            ->assertOk()->assertJsonPath('data.indicators.stock.available_toys', 2);
        $this->getJson('/api/portal/registration-options')->assertForbidden();

        CampaignCodeCounter::query()->create(['campaign_id' => $this->registration->campaign_id, 'last_number' => 1]);
        $manager = User::factory()->create();
        $manager->assignRole(RoleNames::MANAGER);
        $organization = Organization::query()->create(['name' => 'Organización sintética', 'type' => 'jardin_infantil', 'sector_id' => $point->sector_id]);
        $organization->memberships()->create(['user_id' => $manager->id, 'granted_by' => $this->administrator->id, 'granted_at' => now()]);
        $this->switchTo($manager);
        $code = $this->postJson('/api/portal/registrations', [
            'organization_id' => $organization->id,
            'campaign_id' => $this->registration->campaign_id, 'delivery_point_id' => $point->id,
            'child' => ['first_name' => 'Inés', 'last_name' => 'Torres', 'birth_date' => '2021-04-09', 'sex' => 'F', 'sector_id' => $point->sector_id, 'address' => 'Dirección de prueba'],
            'guardian' => ['first_name' => 'Luisa', 'last_name' => 'Torres', 'rut' => '11.111.111-1', 'phone' => '+56912345678'],
            'relationship' => 'madre', 'is_primary' => true, 'authorized_to_collect' => true,
        ])->assertCreated()->json('data.code');
        $this->postJson('/api/portal/registration-search', ['type' => 'code', 'value' => $code])->assertOk()->assertJsonPath('data.0.code', $code);
        $this->getJson('/api/toys')->assertForbidden();

        $this->switchTo($this->administrator);
        $registration = $this->getJson('/api/campaign-registrations/code/'.$code)->assertOk()->json('data.id');
        $this->postJson("/api/campaign-registrations/$registration/assignments", ['toy_id' => $toy, 'delivery_point_id' => $point->id])
            ->assertUnprocessable()->assertJsonValidationErrors('registration');
        $this->postJson("/api/municipal-reviews/$registration/decisions", ['decision' => 'validated'])->assertOk();
        $this->postJson("/api/campaign-registrations/$registration/assignments", ['toy_id' => $toy, 'delivery_point_id' => $point->id])->assertCreated();

        $this->postJson("/api/municipal-reviews/$registration/decisions", ['decision' => 'observed', 'reason' => 'Confirmar antecedentes de retiro'])->assertOk();
        $this->assertDatabaseHas('inventory_balances', ['toy_id' => $toy, 'delivery_point_id' => $point->id, 'on_hand_quantity' => 2, 'reserved_quantity' => 1]);
        $deliverer = User::factory()->create(['delivery_point_id' => $point->id]);
        $deliverer->assignRole(RoleNames::DELIVERER);
        $this->switchTo($deliverer);
        $blocked = $this->postJson('/api/deliveries/lookup', ['code' => $code])->assertOk()->assertJsonPath('data.ready', false);
        $this->post("/api/campaign-registrations/$registration/deliveries", [
            'recipient_type' => 'apoderado', 'recipient_id' => $blocked->json('data.guardians.0.id'), 'recipient_rut' => '11.111.111-1',
            'signature' => $this->png('blocked-signature.png'),
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('registration');
        $this->assertDatabaseHas('inventory_balances', ['toy_id' => $toy, 'delivery_point_id' => $point->id, 'on_hand_quantity' => 2, 'reserved_quantity' => 1]);
        $this->switchTo($this->administrator);
        $this->postJson("/api/municipal-reviews/$registration/decisions", ['decision' => 'validated'])->assertOk();
        $this->switchTo($deliverer);
        $this->getJson('/api/deliveries/pending?search='.$code)->assertOk()->assertJsonPath('data.0.code', $code);
        $guardian = $this->postJson('/api/deliveries/lookup', ['code' => $code])->assertOk()->json('data.guardians.0.id');
        $delivery = $this->post("/api/campaign-registrations/$registration/deliveries", [
            'recipient_type' => 'apoderado', 'recipient_id' => $guardian, 'recipient_rut' => '11.111.111-1',
            'signature' => $this->png('signature.png'), 'photo' => $this->png('photo.png'),
        ], ['Accept' => 'application/json'])->assertCreated()->json('data.delivery_id');

        $this->getJson('/api/deliveries/pending?search='.$code)->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/deliveries?search='.$code)->assertOk()->assertJsonPath('data.0.id', $delivery);
        $this->assertDatabaseHas('delivery_evidence', ['delivery_id' => $delivery]);
        $this->assertDatabaseHas('inventory_balances', ['toy_id' => $toy, 'delivery_point_id' => $point->id, 'on_hand_quantity' => 1, 'reserved_quantity' => 0]);
        $this->assertDatabaseHas('inventory_balances', ['toy_id' => $toy, 'delivery_point_id' => null, 'on_hand_quantity' => 1]);
    }

    public function test_dashboard_summary_reports_the_campaign_flow_only_to_administrators(): void
    {
        $campaign = $this->registration->campaign_id;
        $this->loginAs($this->administrator);
        $this->getJson('/api/dashboard/summary?campaign_id='.$campaign)->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('data.campaign.id', $campaign)
            ->assertJsonPath('data.indicators.enrolled', 1)
            ->assertJsonPath('data.indicators.validated', 0)
            ->assertJsonPath('data.indicators.available', 1)
            ->assertJsonPath('data.indicators.assigned', 1)
            ->assertJsonPath('data.indicators.delivered', 0)
            ->assertJsonPath('data.indicators.pending', 1)
            ->assertJsonMissingPath('data.registrations');
        $this->getJson('/api/dashboard/summary')->assertOk()->assertJsonPath('data.campaign.id', $campaign);
        $this->getJson('/api/dashboard/summary?campaign_id=0')->assertUnprocessable();

        $this->switchTo($this->coordinator);
        $this->getJson('/api/dashboard/summary?campaign_id='.$campaign)->assertForbidden();
        $manager = User::factory()->create();
        $manager->assignRole(RoleNames::MANAGER);
        $this->switchTo($manager);
        $this->getJson('/api/dashboard/summary?campaign_id='.$campaign)->assertForbidden();
    }

    public function test_remote_evidence_is_streamed_without_the_local_disk_and_stays_private(): void
    {
        $this->useRemoteEvidence();
        $objects = [];

        Http::fake(function (Request $request) use (&$objects) {
            $path = parse_url($request->url(), PHP_URL_PATH);
            if ($request->method() === 'POST' && preg_match('~/object/evidencias-entregas/(.+)~', $path, $match)) {
                $objects[$match[1]] = $request->body();

                return Http::response([], 200);
            }

            if ($request->method() === 'GET' && preg_match('~/object/authenticated/evidencias-entregas/(.+)~', $path, $match)) {
                return isset($objects[$match[1]]) ? Http::response($objects[$match[1]], 200) : Http::response([], 404);
            }

            return Http::response([], 500);
        });

        $this->loginAs($this->administrator);
        $request = [
            'recipient_type' => 'apoderado', 'recipient_id' => $this->guardian->id, 'recipient_rut' => '12.345.678-5',
            'signature' => $this->png('signature.png'), 'photo' => $this->png('photo.png'),
        ];
        $url = '/api/campaign-registrations/'.$this->registration->id.'/deliveries';
        $delivery = $this->post($url, $request, ['Accept' => 'application/json'])->assertCreated()->json('data.delivery_id');

        $this->assertCount(2, $objects);
        $photoId = $this->getJson("/api/deliveries/$delivery/evidence")->assertOk()->json('data.0.id');
        $this->getJson("/api/deliveries/$delivery/receipt")->assertOk();
        Storage::fake('local');
        $this->assertSame([], Storage::disk('local')->allFiles());

        $signature = $this->get("/api/deliveries/$delivery/receipt/signature")->assertOk()->assertHeader('Content-Type', 'image/png');
        $photo = $this->get("/api/delivery-evidence/$photoId/download")->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertSame(array_values($objects)[0], $signature->streamedContent());
        $this->assertSame(array_values($objects)[1], $photo->streamedContent());
        $this->assertSame(1, $this->balance->fresh()->on_hand_quantity);
        $this->assertSame(0, $this->balance->fresh()->reserved_quantity);

        $this->post($url, $request, ['Accept' => 'application/json'])->assertUnprocessable();
        $this->assertCount(2, $objects);
        $this->assertSame(1, $this->balance->fresh()->on_hand_quantity);

        $manager = User::factory()->create();
        $manager->assignRole(RoleNames::MANAGER);
        $this->switchTo($manager);
        $before = Http::recorded()->count();
        $this->getJson("/api/delivery-evidence/$photoId/download")->assertNotFound();
        $this->assertSame($before, Http::recorded()->count());
    }

    public function test_failed_remote_photo_rolls_back_delivery_and_removes_unreferenced_signature(): void
    {
        $this->useRemoteEvidence();
        Http::fake([
            'https://storagetest.supabase.co/storage/v1/object/evidencias-entregas/delivery-signatures/*' => Http::response([], 200),
            'https://storagetest.supabase.co/storage/v1/object/evidencias-entregas/delivery-evidence/*' => Http::response([], 503),
            'https://storagetest.supabase.co/storage/v1/object/evidencias-entregas' => Http::response([], 200),
        ]);

        $this->loginAs($this->administrator);
        $this->post('/api/campaign-registrations/'.$this->registration->id.'/deliveries', [
            'recipient_type' => 'apoderado', 'recipient_id' => $this->guardian->id, 'recipient_rut' => '12.345.678-5',
            'signature' => $this->png('signature.png'), 'photo' => $this->png('photo.png'),
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('photo');

        $this->assertDatabaseMissing('deliveries', ['campaign_registration_id' => $this->registration->id]);
        $this->assertSame(2, $this->balance->fresh()->on_hand_quantity);
        $this->assertSame(1, $this->balance->fresh()->reserved_quantity);
        Http::assertSent(fn (Request $request): bool => $request->method() === 'DELETE'
            && str_starts_with($request->data()['prefixes'][0], 'delivery-signatures/'));
    }

    private function useRemoteEvidence(): void
    {
        Http::preventStrayRequests();
        config(['filesystems.delivery_evidence' => [
            'driver' => 'supabase', 'url' => 'https://storagetest.supabase.co', 'key' => 'test-key',
        ]]);
    }

    public function test_pickup_qr_uses_the_same_delivery_workflow_as_manual_lookup(): void
    {
        $this->registration->update(['validation_status' => 'validated']);
        $registration = $this->registration->fresh();
        $point = $registration->deliveryPoint;
        $qr = PickupQr::issue($registration);
        $this->assertMatchesRegularExpression('/\ANSM1\.[A-Za-z0-9_-]+\z/', $qr);
        $this->assertNotSame($qr, PickupQr::issue($registration));
        $this->assertStringNotContainsString($registration->code, $qr);
        $this->assertStringNotContainsString($registration->child->first_name, $qr);
        $this->assertStringNotContainsString('12.345.678-5', $qr);

        $lookup = '/api/deliveries/lookup';
        $this->postJson($lookup, ['qr' => $qr])->assertUnauthorized();
        $this->loginAs($this->administrator);
        $this->postJson($lookup, ['qr' => $qr])->assertForbidden();

        $otherPoint = DeliveryPoint::query()->create(['sector_id' => $point->sector_id, 'code' => 'OTHER-QR', 'name' => 'Otro punto']);
        $outsider = User::factory()->create(['delivery_point_id' => $otherPoint->id]);
        $outsider->assignRole(RoleNames::DELIVERER);
        $this->switchTo($outsider);
        $outside = $this->postJson($lookup, ['qr' => $qr])->assertNotFound()->json('message');

        $deliverer = User::factory()->create(['delivery_point_id' => $point->id]);
        $deliverer->assignRole(RoleNames::DELIVERER);
        $this->switchTo($deliverer);
        $encode = fn (string $reference): string => 'NSM1.'.rtrim(strtr(Crypt::encryptString($reference), '+/', '-_'), '=');
        $manipulated = substr_replace($qr, $qr[25] === 'A' ? 'B' : 'A', 25, 1);
        foreach (['https://example.invalid/', '<script>void 0</script>', 'NSM0.fake', $qr.' ', $manipulated, $encode('pickup-v1:999999:'.$registration->campaign_id), $encode('pickup-v1:'.$registration->id.':999999')] as $payload) {
            $this->postJson($lookup, ['qr' => $payload])->assertNotFound()->assertJsonPath('message', $outside);
        }
        $this->postJson($lookup, ['qr' => $qr, 'code' => $registration->code])->assertUnprocessable();
        $this->postJson($lookup, ['qr' => str_repeat('A', 486)])->assertUnprocessable();
        foreach (['pending', 'observed'] as $status) {
            $registration->update(['validation_status' => $status]);
            $this->assertNull(PickupQr::issue($registration));
            $this->postJson($lookup, ['qr' => $qr])->assertOk()->assertJsonPath('data.ready', false);
        }
        $registration->update(['validation_status' => 'validated', 'status' => RegistrationStatus::Cancelled, 'cancelled_at' => now(), 'cancellation_reason' => 'Anulación de prueba']);
        $this->assertNull(PickupQr::issue($registration));
        $this->postJson($lookup, ['qr' => $qr])->assertOk()->assertJsonPath('data.ready', false);
        $registration->update(['status' => RegistrationStatus::ToyAssigned, 'cancelled_at' => null, 'cancellation_reason' => null]);
        $registration->child->update(['duplicate_review_status' => 'duplicado_confirmado']);
        $this->postJson($lookup, ['qr' => $qr])->assertOk()->assertJsonPath('data.ready', false);
        $registration->child->update(['duplicate_review_status' => 'no_aplica']);
        $this->balance->fresh()->update(['reserved_quantity' => 0]);
        $this->postJson($lookup, ['qr' => $qr])->assertOk()->assertJsonPath('data.ready', false);
        $this->balance->fresh()->update(['reserved_quantity' => 1]);
        $manual = $this->postJson($lookup, ['code' => $registration->code])->assertOk()->assertJsonPath('data.ready', true)->json('data');
        $this->postJson($lookup, ['qr' => $qr])->assertOk()->assertExactJson(['data' => $manual]);
        $this->postJson($lookup, ['qr' => $qr])->assertOk()->assertExactJson(['data' => $manual]);
        $confirm = "/api/campaign-registrations/{$registration->id}/deliveries";
        $receiver = ['recipient_type' => 'apoderado', 'recipient_id' => $this->guardian->id, 'recipient_rut' => '12.345.678-5'];
        $this->postJson($confirm, $receiver)->assertUnprocessable()->assertJsonValidationErrors('signature');
        $blank = UploadedFile::fake()->image('blanca.png', 32, 16);
        $this->post($confirm, $receiver + ['signature' => $blank], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('signature');
        $this->post($confirm, $receiver + [
            'signature' => $this->png('firma.png'),
            'photo' => UploadedFile::fake()->createWithContent('foto.png', 'sin imagen'),
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('photo');
        $this->assertSame(1, $this->balance->fresh()->reserved_quantity);
        $this->assertDatabaseMissing('deliveries', ['campaign_registration_id' => $registration->id]);
        $delivery = $this->post($confirm, $receiver + ['signature' => $this->png('firma.png')], ['Accept' => 'application/json'])
            ->assertCreated()->json('data.delivery_id');
        $this->postJson($lookup, ['qr' => $qr])->assertOk()->assertJsonPath('data.ready', false)->assertJsonPath('data.status', 'entregado');
        $this->post($confirm, $receiver + ['signature' => $this->png('firma.png')], ['Accept' => 'application/json'])->assertUnprocessable();
        $this->assertSame(1, $this->balance->fresh()->on_hand_quantity);
        $this->assertSame(0, $this->balance->fresh()->reserved_quantity);
        $this->assertDatabaseMissing('delivery_evidence', ['delivery_id' => $delivery]);
        $this->getJson("/api/deliveries/$delivery/receipt")->assertOk()->assertJsonPath('data.campaign', $registration->campaign->name);
        $this->get("/api/deliveries/$delivery/receipt/signature")->assertOk();
        $this->switchTo($outsider);
        $this->get("/api/deliveries/$delivery/receipt/signature")->assertNotFound();
        $this->switchTo($deliverer);
        $deliverer->update(['is_active' => false]);
        auth()->forgetGuards();
        $this->postJson($lookup, ['qr' => $qr])->assertUnauthorized();
    }

    public function test_deliverer_processes_only_the_assigned_point(): void
    {
        $point = $this->registration->deliveryPoint;
        $otherPoint = DeliveryPoint::query()->create(['sector_id' => $point->sector_id, 'code' => 'PT-E1-OTHER', 'name' => 'Otro punto']);
        $deliverer = User::factory()->create(['delivery_point_id' => $point->id]);
        $deliverer->assignRole(RoleNames::DELIVERER);
        $outsider = User::factory()->create(['delivery_point_id' => $otherPoint->id]);
        $outsider->assignRole(RoleNames::DELIVERER);

        $confirm = "/api/campaign-registrations/{$this->registration->id}/deliveries";
        $authorizations = "/api/campaign-registrations/{$this->registration->id}/delivery-authorizations";
        $payload = fn (): array => [
            'recipient_type' => 'apoderado', 'recipient_id' => $this->guardian->id,
            'recipient_rut' => '12.345.678-5', 'signature' => $this->png('signature.png'),
        ];
        $this->loginAs($this->administrator);
        $this->getJson($authorizations)->assertNotFound();
        $this->postJson($authorizations)->assertNotFound();
        $this->switchTo($outsider);
        $this->getJson('/api/deliveries/pending')->assertOk()->assertJsonCount(0, 'data');
        $this->postJson('/api/deliveries/lookup', ['code' => $this->registration->code])->assertNotFound();
        $this->post($confirm, $payload(), ['Accept' => 'application/json'])->assertNotFound();

        $this->switchTo($deliverer);
        $this->getJson('/api/deliveries/pending')->assertOk()->assertJsonPath('data.0.id', $this->registration->id);
        $this->postJson('/api/deliveries/lookup', ['code' => $this->registration->code])->assertOk();
        $delivery = $this->post($confirm, $payload(), ['Accept' => 'application/json'])->assertCreated()->json('data.delivery_id');
        $this->post($confirm, $payload(), ['Accept' => 'application/json'])->assertUnprocessable();
        $this->getJson('/api/deliveries/pending')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/deliveries')->assertOk()->assertJsonPath('data.0.id', $delivery);
        $this->getJson("/api/deliveries/$delivery/receipt")->assertOk();
        $this->get("/api/deliveries/$delivery/receipt/signature")->assertOk();
        $this->assertSame(1, $this->balance->fresh()->on_hand_quantity);
        $this->assertSame(0, $this->balance->fresh()->reserved_quantity);

        $this->switchTo($outsider);
        $this->getJson('/api/deliveries')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/deliveries/$delivery/receipt")->assertNotFound();
        $this->get("/api/deliveries/$delivery/receipt/signature")->assertNotFound();
        $this->getJson("/api/deliveries/$delivery/evidence")->assertNotFound();
    }

    public function test_delivery_void_reversal_and_redelivery_preserve_both_receipts(): void
    {
        $service = app(DeliveryService::class);
        $firstReceipt = $service->deliver($this->administrator, $this->registration, $this->guardian, $this->png('signature.png'));
        $firstDelivery = $firstReceipt->delivery()->firstOrFail();
        $firstHash = $firstReceipt->signature_sha256;

        $this->assertSame(1, $this->balance->fresh()->on_hand_quantity);
        $this->assertSame(0, $this->balance->fresh()->reserved_quantity);
        $this->assertDatabaseHas('inventory_movements', ['delivery_id' => $firstDelivery->id, 'movement_type' => InventoryMovementType::Delivery->value]);
        Storage::disk('local')->assertExists($firstReceipt->signature_storage_key);

        $service->void($this->administrator, $this->coordinator, $firstDelivery, 'Error de entrega');
        $this->assertSame(DeliveryStatus::Voided, $firstDelivery->fresh()->status);
        $this->assertSame(2, $this->balance->fresh()->on_hand_quantity);
        $this->assertSame(1, $this->balance->fresh()->reserved_quantity);
        $this->assertDatabaseHas('inventory_movements', [
            'delivery_id' => $firstDelivery->id,
            'movement_type' => InventoryMovementType::DeliveryReversal->value,
            'reversal_of_movement_id' => DB::table('inventory_movements')->where('delivery_id', $firstDelivery->id)->where('movement_type', InventoryMovementType::Delivery->value)->value('id'),
        ]);

        $secondReceipt = $service->deliver($this->administrator, $this->registration, $this->guardian, $this->png('signature-again.png'));
        $this->assertNotSame($firstReceipt->id, $secondReceipt->id);
        $this->assertSame($firstHash, $firstReceipt->fresh()->signature_sha256);
        $this->assertSame(2, $this->registration->deliveries()->count());
        $this->assertSame(2, $this->registration->deliveries()->whereHas('receipt')->count());
        $this->assertSame(1, $this->balance->fresh()->on_hand_quantity);
        $this->assertSame(0, $this->balance->fresh()->reserved_quantity);
    }

    public function test_code_is_revoked_on_reissue_and_consumed_only_after_valid_delivery(): void
    {
        $service = app(DeliveryAuthorizationService::class);
        $old = $service->issueCode($this->administrator, $this->registration, $this->guardian, 'Pedro Soto', '12.345.678-5');
        $new = $service->issueCode($this->administrator, $this->registration, $this->guardian, 'Pedro Soto', '12.345.678-5');

        $this->assertMatchesRegularExpression('/^\d{6}$/', $new['code']);
        $this->assertNotNull($old['authorization']->fresh()->revoked_at);
        $this->assertNull($old['authorization']->fresh()->code_hmac);
        $this->assertTrue($service->matchesCode($new['authorization'], $new['code']));
        $this->assertNotSame($new['code'], $new['authorization']->code_hmac);

        $receipt = app(DeliveryService::class)->deliver(
            $this->administrator,
            $this->registration,
            $new['authorization'],
            $this->png('signature.png'),
            $new['code'],
            '12.345.678-5',
        );

        $authorization = $new['authorization']->fresh();
        $this->assertNotNull($authorization->consumed_at);
        $this->assertNull($authorization->code_hmac);
        $this->assertSame($new['authorization']->id, $receipt->delivery()->value('delivery_authorization_id'));
        $this->assertFalse($service->matchesCode($authorization, $new['code']));
    }

    public function test_invalid_or_expired_authorization_counts_attempts_and_never_delivers(): void
    {
        $issued = app(DeliveryAuthorizationService::class)->issueCode(
            $this->administrator, $this->registration, $this->guardian, 'Pedro Soto', '12.345.678-5',
        );

        try {
            app(DeliveryService::class)->deliver(
                $this->administrator, $this->registration, $issued['authorization'],
                $this->png('signature.png'), '000000', '12.345.678-5',
            );
            $this->fail('El código incorrecto debe rechazar la entrega.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('authorization', $exception->errors());
        }

        $authorization = $issued['authorization']->fresh();
        $this->assertSame(1, $authorization->failed_attempts);
        $this->assertNull($authorization->consumed_at);
        $this->assertSame(0, $this->registration->deliveries()->count());
    }

    public function test_expired_revoked_wrong_rut_and_consumed_codes_are_rejected(): void
    {
        $service = app(DeliveryAuthorizationService::class);
        $deliveryService = app(DeliveryService::class);
        $expired = $service->issueCode($this->administrator, $this->registration, $this->guardian, 'Pedro Soto', '12.345.678-5');
        DB::table('delivery_authorizations')->where('id', $expired['authorization']->id)
            ->update(['expires_at' => DB::raw("CURRENT_TIMESTAMP - INTERVAL '1 minute'")]);
        $this->assertTrue($expired['authorization']->fresh()->expires_at->isPast());

        try {
            $deliveryService->deliver($this->administrator, $this->registration, $expired['authorization'], $this->png('expired.png'), $expired['code'], '12.345.678-5');
            $this->fail('El código vencido debe rechazarse.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('authorization', $exception->errors());
        }

        $revoked = $service->issueCode($this->administrator, $this->registration, $this->guardian, 'Pedro Soto', '12.345.678-5');
        $current = $service->issueCode($this->administrator, $this->registration, $this->guardian, 'Pedro Soto', '12.345.678-5');
        $this->assertNotNull($revoked['authorization']->fresh()->revoked_at);

        try {
            $deliveryService->deliver($this->administrator, $this->registration, $revoked['authorization'], $this->png('revoked.png'), $revoked['code'], '12.345.678-5');
            $this->fail('El código revocado debe rechazarse.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('authorization', $exception->errors());
        }

        try {
            $deliveryService->deliver($this->administrator, $this->registration, $current['authorization'], $this->png('wrong-rut.png'), $current['code'], '11.111.111-1');
            $this->fail('El código asociado a otro RUT debe rechazarse.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('authorization', $exception->errors());
        }

        $this->assertSame(1, $current['authorization']->fresh()->failed_attempts);
        $deliveryService->deliver($this->administrator, $this->registration, $current['authorization'], $this->png('valid-rut.png'), $current['code'], '12.345.678-5');
        $this->assertNotNull($current['authorization']->fresh()->consumed_at);
        $this->assertFalse($service->matchesCode($current['authorization']->fresh(), $current['code']));
    }

    public function test_deliverer_can_read_own_receipt_and_download_private_signature_with_audit(): void
    {
        $deliverer = User::factory()->create(['delivery_point_id' => $this->registration->delivery_point_id]);
        $deliverer->assignRole(RoleNames::DELIVERER);
        $receipt = app(DeliveryService::class)->deliver(
            $deliverer, $this->registration, $this->guardian, $this->png('signature.png'),
        );
        $delivery = $receipt->delivery()->firstOrFail();

        $this->loginAs($deliverer);
        $this->getJson("/api/deliveries/{$delivery->id}/receipt")
            ->assertOk()->assertJsonPath('data.receipt_uuid', $receipt->receipt_uuid);
        $this->get("/api/deliveries/{$delivery->id}/receipt/signature")->assertOk();
        $photoResponse = $this->postJson("/api/deliveries/{$delivery->id}/evidence", ['photo' => $this->png('deliverer-photo.png')])->assertCreated();
        $this->get('/api/delivery-evidence/'.$photoResponse->json('data.id').'/download')->assertOk();
        $this->assertDatabaseHas('activity_logs', ['event' => 'delivery.receipt_viewed', 'actor_user_id' => $deliverer->id]);
        $this->assertDatabaseHas('activity_logs', ['event' => 'delivery.signature_downloaded', 'actor_user_id' => $deliverer->id]);
        $this->assertDatabaseHas('activity_logs', ['event' => 'delivery.photo_downloaded', 'actor_user_id' => $deliverer->id]);
    }

    public function test_coordinator_can_view_receipt_and_download_signature_and_photo(): void
    {
        $receipt = app(DeliveryService::class)->deliver($this->administrator, $this->registration, $this->guardian, $this->png('coordinator-signature.png'));
        $delivery = $receipt->delivery()->firstOrFail();
        $evidence = app(DeliveryEvidenceService::class)->uploadPhoto($this->administrator, $delivery, $this->png('coordinator-photo.png'));
        $this->loginAs($this->coordinator);

        $this->getJson("/api/deliveries/{$delivery->id}/receipt")->assertOk();
        $this->get("/api/deliveries/{$delivery->id}/receipt/signature")->assertOk();
        $this->get("/api/delivery-evidence/{$evidence->id}/download")->assertOk();
        $this->assertDatabaseHas('activity_logs', ['event' => 'delivery.photo_downloaded', 'actor_user_id' => $this->coordinator->id]);
    }

    public function test_manager_cannot_upload_view_or_download_evidence(): void
    {
        $receipt = app(DeliveryService::class)->deliver($this->administrator, $this->registration, $this->guardian, $this->png('manager-signature.png'));
        $delivery = $receipt->delivery()->firstOrFail();
        $manager = User::factory()->create();
        $manager->assignRole(RoleNames::MANAGER);
        $this->loginAs($manager);

        $this->getJson("/api/deliveries/{$delivery->id}/receipt")->assertNotFound();
        $this->get("/api/deliveries/{$delivery->id}/receipt/signature")->assertNotFound();
        $this->postJson("/api/deliveries/{$delivery->id}/void-approval", [
            'operator_id' => $this->administrator->id, 'reason' => 'Prueba',
        ])->assertForbidden();
        $this->postJson("/api/deliveries/{$delivery->id}/evidence", ['photo' => $this->png('manager-photo.png')])->assertNotFound();
        $evidenceId = app(DeliveryEvidenceService::class)->uploadPhoto($this->administrator, $delivery, $this->png('admin-photo.png'))->id;
        $this->get("/api/delivery-evidence/{$evidenceId}/download")->assertNotFound();
    }

    public function test_administrator_can_view_download_and_upload_evidence_by_http(): void
    {
        $receipt = app(DeliveryService::class)->deliver($this->administrator, $this->registration, $this->guardian, $this->png('admin-signature.png'));
        $delivery = $receipt->delivery()->firstOrFail();
        $this->loginAs($this->administrator);

        $this->getJson("/api/deliveries/{$delivery->id}/receipt")->assertOk();
        $this->get("/api/deliveries/{$delivery->id}/receipt/signature")->assertOk();
        $response = $this->postJson("/api/deliveries/{$delivery->id}/evidence", ['photo' => $this->png('admin-photo.png')])->assertCreated();
        $this->get("/api/delivery-evidence/{$response->json('data.id')}/download")->assertOk();
    }

    public function test_deliverer_cannot_access_receipt_or_evidence_from_another_point(): void
    {
        $owner = User::factory()->create(['delivery_point_id' => $this->registration->delivery_point_id]);
        $owner->assignRole(RoleNames::DELIVERER);
        $receipt = app(DeliveryService::class)->deliver($owner, $this->registration, $this->guardian, $this->png('foreign-signature.png'));
        $delivery = $receipt->delivery()->firstOrFail();
        $evidence = app(DeliveryEvidenceService::class)->uploadPhoto($this->administrator, $delivery, $this->png('foreign-photo.png'));
        $outside = DeliveryPoint::query()->create([
            'sector_id' => $this->registration->deliveryPoint->sector_id, 'code' => 'OUTSIDE-E1', 'name' => 'Punto ajeno',
        ]);
        $other = User::factory()->create(['delivery_point_id' => $outside->id]);
        $other->assignRole(RoleNames::DELIVERER);
        $this->loginAs($other);

        $this->getJson("/api/deliveries/{$delivery->id}/receipt")->assertNotFound();
        $this->get("/api/deliveries/{$delivery->id}/receipt/signature")->assertNotFound();
        $this->get("/api/delivery-evidence/{$evidence->id}/download")->assertNotFound();
        $this->getJson("/api/deliveries/{$delivery->id}/evidence")->assertNotFound();
        $this->getJson('/api/deliveries')->assertOk()->assertJsonPath('total', 0);
    }

    public function test_assignment_routes_validate_age_point_duplicates_and_stock(): void
    {
        $this->loginAs($this->administrator);
        $path = '/api/campaign-registrations/'.$this->registration->id;
        $assignment = $this->registration->assignments()->firstOrFail();
        $payload = ['toy_id' => $this->balance->toy_id, 'delivery_point_id' => $this->balance->delivery_point_id];
        $this->getJson($path.'/assignments')->assertOk()->assertJsonPath('data.0.id', $assignment->id);
        $this->postJson($path.'/assignments', $payload)->assertUnprocessable()->assertJsonValidationErrors('toy_id');
        $this->postJson($path.'/assignments/'.$assignment->id.'/cancel', ['reason' => ''])->assertUnprocessable();
        $this->postJson($path.'/assignments/'.$assignment->id.'/cancel', ['reason' => 'Reserva de prueba'])->assertOk();
        $this->postJson($path.'/assignments/'.$assignment->id.'/cancel', ['reason' => 'Reintento'])->assertUnprocessable();
        $this->assertSame(0, $this->balance->refresh()->reserved_quantity);
        $this->balance->toy->update(['recommended_age_max' => 5]);
        $this->getJson($path.'/assignment-options')->assertOk()->assertJsonPath('total', 0);
        $this->postJson($path.'/assignments', $payload)->assertUnprocessable();
        $this->balance->toy->update(['recommended_age_max' => 6]);
        $this->getJson($path.'/assignment-options?search=SKU-DEL')->assertOk()->assertJsonPath('data.0.available_quantity', 2);
        $this->postJson($path.'/assignments', array_replace($payload, ['delivery_point_id' => 1 + $this->balance->delivery_point_id]))
            ->assertUnprocessable()->assertJsonValidationErrors('delivery_point_id');
        $this->balance->update(['on_hand_quantity' => 0]);
        $this->postJson($path.'/assignments', $payload)->assertUnprocessable();
        $this->balance->update(['on_hand_quantity' => 2]);
        $this->postJson($path.'/assignments', $payload + ['quantity' => 50, 'assigned_by' => 0, 'status' => 'entregado'])
            ->assertCreated()->assertJsonPath('data.quantity', 1)->assertJsonPath('data.assigned_by', $this->administrator->id)
            ->assertJsonPath('data.status', 'reservado');
        $this->assertSame(RegistrationStatus::ToyAssigned, $this->registration->refresh()->status);
        $this->assertSame(1, $this->balance->refresh()->reserved_quantity);
        $this->assertDatabaseHas('activity_logs', ['event' => 'inventory.reservation_cancelled', 'actor_user_id' => $this->administrator->id]);
    }

    public function test_guardian_delivery_requires_matching_rut_and_signature_and_supports_two_user_reversal(): void
    {
        $path = '/api/campaign-registrations/'.$this->registration->id.'/deliveries';
        $this->getJson('/api/deliveries')->assertUnauthorized();
        $this->loginAs($this->administrator);
        $this->getJson('/api/deliveries/pending?search='.$this->registration->code)->assertOk()->assertJsonPath('total', 1);
        $this->postJson('/api/deliveries/lookup', ['code' => $this->registration->code])
            ->assertOk()->assertJsonPath('data.guardians.0.id', $this->guardian->id);
        $payload = ['recipient_type' => 'apoderado', 'recipient_id' => $this->guardian->id,
            'recipient_rut' => '11.111.111-1', 'delivered_by' => 0, 'child_id' => 0, 'voided_by' => 0];
        $this->postJson($path, $payload)->assertUnprocessable()->assertJsonValidationErrors('signature');
        $headers = ['Accept' => 'application/json'];
        $signed = fn (): array => $payload + ['signature' => $this->png('invalid-rut-signature.png')];
        $this->post($path, $signed(), $headers)->assertUnprocessable()->assertJsonValidationErrors('recipient_rut');
        $payload['recipient_rut'] = '12.345.678-5';
        $signed = fn (): array => $payload + ['signature' => $this->png('signature.png')];
        $delivery = $this->post($path, $signed(), $headers)->assertCreated()->json('data.delivery_id');
        $this->post($path, $signed(), $headers)->assertUnprocessable();
        $root = '/api/deliveries/'.$delivery;
        $this->getJson($root.'/receipt')->assertOk()->assertJsonPath('data.signature_mime_type', 'image/png')
            ->assertJsonPath('data.delivery_point.id', $this->balance->delivery_point_id)->assertJsonMissingPath('data.signature_storage_key');
        $this->get($root.'/receipt/signature')->assertOk();
        $this->assertDatabaseHas('deliveries', ['id' => $delivery, 'delivered_by' => $this->administrator->id, 'voided_by' => null]);
        $this->assertSame(1, $this->balance->refresh()->on_hand_quantity);
        $this->assertSame(0, $this->balance->reserved_quantity);
        $reason = 'Corregir entrega ficticia';
        $this->postJson($root.'/void-approval', ['operator_id' => $this->administrator->id, 'reason' => $reason])->assertUnprocessable();
        $this->postJson($root.'/void', ['approval' => 'inválida', 'reason' => $reason])->assertUnprocessable();
        $this->switchTo($this->coordinator);
        $approval = $this->postJson($root.'/void-approval', ['operator_id' => $this->administrator->id, 'reason' => $reason])
            ->assertCreated()->json('data.approval');
        $this->postJson($root.'/void', ['approval' => $approval, 'reason' => $reason])->assertUnprocessable();
        $this->switchTo($this->administrator);
        $this->postJson($root.'/void', ['approval' => $approval, 'reason' => 'Motivo diferente'])->assertUnprocessable();
        $this->postJson($root.'/void', ['approval' => $approval, 'reason' => $reason])->assertOk()
            ->assertJsonPath('data.status', 'anulada')->assertJsonPath('data.void_approved_by', $this->coordinator->id);
        $this->postJson($root.'/void', ['approval' => $approval, 'reason' => $reason])->assertUnprocessable();
        $this->getJson($root.'/receipt')->assertOk()->assertJsonPath('data.delivery_status', 'anulada');
        $this->getJson('/api/deliveries?status=anulada')->assertOk()->assertJsonPath('data.0.void_reason', $reason)
            ->assertJsonPath('data.0.void_approved_by', $this->coordinator->id);
        $this->assertSame(2, $this->balance->refresh()->on_hand_quantity);
        $this->assertSame(1, $this->balance->reserved_quantity);
        $this->assertSame(RegistrationStatus::ToyAssigned, $this->registration->refresh()->status);
        $this->assertDatabaseHas('activity_logs', ['event' => 'delivery.void_approval_issued', 'actor_user_id' => $this->coordinator->id]);
        $this->assertDatabaseHas('activity_logs', ['event' => 'delivery.voided', 'actor_user_id' => $this->administrator->id]);
    }

    public function test_third_party_http_operations_are_retired_and_cannot_consume_historical_codes(): void
    {
        $issued = app(DeliveryAuthorizationService::class)->issueCode($this->administrator, $this->registration, $this->guardian, 'Tercero ficticio', '11.111.111-1');
        $authorization = $issued['authorization'];
        $this->loginAs($this->administrator);
        $root = '/api/campaign-registrations/'.$this->registration->id;
        $path = $root.'/delivery-authorizations';
        $this->getJson($path)->assertNotFound();
        $this->postJson($path, ['method' => 'codigo_unico'])->assertNotFound();
        $this->postJson($path.'/'.$authorization->id.'/revoke')->assertNotFound();
        $this->postJson('/api/deliveries/lookup', ['code' => $this->registration->code])->assertOk()
            ->assertJsonMissingPath('data.authorizations');
        $this->post($root.'/deliveries', [
            'recipient_type' => 'tercero_autorizado', 'recipient_id' => $authorization->id,
            'recipient_rut' => '11.111.111-1', 'code' => $issued['code'], 'signature' => $this->png('signature.png'),
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('recipient_type');
        $this->assertNull($authorization->fresh()->consumed_at);
        $this->assertNull($authorization->fresh()->revoked_at);
        $this->assertSame(2, $this->balance->fresh()->on_hand_quantity);
    }

    #[DataProvider('expirationTimeZones')]
    public function test_historical_code_expiration_remains_consistent_across_timezones(string $zone): void
    {
        DB::selectOne("SELECT set_config('TimeZone', ?, true)", [$zone]);
        $this->assertSame($zone, DB::scalar('SHOW TimeZone'));
        config(['services.delivery_authorization_code_ttl_minutes' => 10]);
        $start = Carbon::parse('2026-11-22T13:14:15.123456Z');
        $expires = $start->copy()->addMinutes(10)->startOfSecond();
        try {
            $this->travelTo($start);
            $issued = app(DeliveryAuthorizationService::class)->issueCode($this->administrator, $this->registration, $this->guardian, 'Tercero ficticio', '11.111.111-1');
            $authorization = $issued['authorization']->fresh();
            $this->assertSame($expires->toISOString(), $authorization->expires_at->toISOString());
            $this->travelTo($expires->copy()->subMicrosecond());
            $this->assertFalse($authorization->hasExpired());
            $this->travelTo($expires);
            $this->assertTrue($authorization->hasExpired());
            try {
                app(DeliveryService::class)->deliver($this->administrator, $this->registration, $authorization, $this->png('signature.png'), $issued['code'], '11.111.111-1');
                $this->fail('La autorización vencida debe rechazarse.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('authorization', $exception->errors());
            }
            $this->assertNull($authorization->fresh()->consumed_at);
            $this->assertSame(2, $this->balance->fresh()->on_hand_quantity);
        } finally {
            $this->travelBack();
        }
    }

    public static function expirationTimeZones(): array
    {
        return [['UTC'], ['America/Mexico_City'], ['Asia/Kathmandu']];
    }

    public function test_retired_in_person_route_does_not_change_historical_authorization(): void
    {
        $authorization = app(DeliveryAuthorizationService::class)->documentInPerson(
            $this->administrator, $this->registration, $this->guardian, 'Tercera ficticia', '11.111.111-1', 'ACTA-TEST-01',
        );
        $this->loginAs($this->administrator);
        $root = '/api/campaign-registrations/'.$this->registration->id;
        $this->postJson($root.'/delivery-authorizations', ['method' => 'presencial'])->assertNotFound();
        $this->postJson($root.'/deliveries', ['recipient_type' => 'tercero_autorizado', 'recipient_id' => $authorization->id, 'recipient_rut' => '11.111.111-1'])
            ->assertUnprocessable()->assertJsonValidationErrors('recipient_type');
        $this->assertDatabaseHas('delivery_authorizations', ['id' => $authorization->id, 'documentation_reference' => 'ACTA-TEST-01', 'code_hmac' => null]);
        $this->assertDatabaseHas('activity_logs', ['event' => 'delivery.authorization_documented', 'actor_user_id' => $this->administrator->id]);
    }

    private function switchTo(User $user): void
    {
        $this->postJson('/api/logout')->assertNoContent();
        $this->defaultCookies = [];
        auth()->forgetGuards();
        $this->loginAs($user);
    }

    private function loginAs(User $user): void
    {
        $this->withHeader('Origin', 'http://localhost:5173');
        $user->forceFill(['password' => 'TestPassword123'])->save();
        $response = $this->postJson('/api/login', ['email' => $user->email, 'password' => 'TestPassword123'])->assertOk();
        $cookie = $response->getCookie(config('session.cookie'), false);
        $this->assertNotNull($cookie);
        $this->withCookie($cookie->getName(), $cookie->getValue());
    }

    private function png(string $name): UploadedFile
    {
        $bytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAwAAAAMCAYAAABWdVznAAAAXklEQVR4AZXBWw2AQAxFwcM1USX1UMn1UCVVAXxAQja8dmZZd0wQk8TBwvlDHDoLC+eLuOgsLJw3YtBZWDhPxI3OwsK5Ix50FhbOSLzoLCycK/Ghs7BwTuKHzuIkJm0jRRwU4VczAQAAAABJRU5ErkJggg==', true);

        return UploadedFile::fake()->createWithContent($name, $bytes);
    }
}
