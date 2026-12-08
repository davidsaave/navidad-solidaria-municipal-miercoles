<?php

namespace Tests\Feature;

use App\Enums\CampaignStatus;
use App\Enums\RegistrationStatus;
use App\Models\ActivityLog;
use App\Models\Campaign;
use App\Models\CampaignRegistration;
use App\Models\Child;
use App\Models\Delivery;
use App\Models\DeliveryPoint;
use App\Models\InventoryBalance;
use App\Models\Organization;
use App\Models\Sector;
use App\Models\Toy;
use App\Models\ToyCategory;
use App\Models\User;
use App\Services\ChildGuardianService;
use App\Services\GuardianRegistrationService;
use App\Services\InventoryService;
use App\Support\IdCardScan;
use App\Support\RoleNames;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** CR-06 (escaneo de la cédula) y CR-07 (retiro subsidiario por la junta de vecinos). */
class SubsidiaryPickupAndIdScanTest extends TestCase
{
    use DatabaseTransactions;

    private const GUARDIAN_RUT = '12.345.678-5';

    private const REPRESENTATIVE_RUT = '11.111.111-1';

    private const JUSTIFICATION = 'La apoderada no tiene RUN y la junta de vecinos retira en su nombre.';

    private CampaignRegistration $registration;

    private int $guardianId;

    private Organization $junta;

    private Sector $sector;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(RolePermissionSeeder::class);
        $admin = User::factory()->create();
        $admin->assignRole(RoleNames::ADMINISTRATOR);
        $this->actingAs($admin);

        $this->sector = Sector::query()->create(['code' => 'M3', 'name' => 'Territorio sintético M3']);
        $point = DeliveryPoint::query()->create(['sector_id' => $this->sector->id, 'code' => 'P-M3', 'name' => 'Punto sintético M3']);
        $campaign = Campaign::query()->create(['name' => 'Campaña sintética M3', 'year' => 2026, 'status' => CampaignStatus::Open, 'starts_on' => '2026-12-01']);
        $point->schedules()->create(['campaign_id' => $campaign->id, 'delivery_date' => '2026-12-20', 'starts_at' => '09:00', 'ends_at' => '13:00']);
        $this->junta = Organization::query()->create(['sector_id' => $this->sector->id, 'name' => 'Junta sintética M3', 'type' => 'junta_vecinos', 'is_active' => true]);
        $child = Child::query()->create([
            'first_name' => 'Niño', 'last_name' => 'Sintético M3', 'birth_date' => '2020-03-03',
            'status' => 'active', 'duplicate_review_status' => 'no_aplica', 'created_by' => $admin->id,
        ]);
        $this->registration = CampaignRegistration::query()->create([
            'campaign_id' => $campaign->id, 'child_id' => $child->id, 'delivery_point_id' => $point->id, 'organization_id' => $this->junta->id,
            'sequence_number' => 1, 'code' => 'NAV-2026-000301', 'status' => RegistrationStatus::Registered,
            'registered_at' => now(), 'created_by' => $admin->id,
        ]);
        $guardian = app(GuardianRegistrationService::class)->create($admin, ['first_name' => 'Persona adulta', 'last_name' => 'Sintética', 'rut' => self::GUARDIAN_RUT]);
        app(ChildGuardianService::class)->link($admin, $child, $guardian, ['relationship' => 'madre', 'authorized_to_collect' => true]);
        $this->guardianId = $guardian->id;
        $toy = Toy::query()->create(['toy_category_id' => ToyCategory::query()->create(['name' => 'Categoría M3'])->id, 'sku' => 'SKU-M3', 'name' => 'Juguete M3']);
        InventoryBalance::query()->create(['toy_id' => $toy->id, 'delivery_point_id' => $point->id, 'on_hand_quantity' => 1, 'reserved_quantity' => 0]);
        app(InventoryService::class)->reserve($admin, $this->registration, $toy, 1);
    }

    public function test_the_run_is_read_from_the_qr_and_the_pdf417_of_the_id_card(): void
    {
        $this->assertSame('12345678-5', IdCardScan::run('qr', $this->qr('12345678-5')));
        $this->assertSame('12345678-5', IdCardScan::run('pdf417', '123456785SINTETICO'));
        $this->assertSame('7654321-6', IdCardScan::run('pdf417', '07654321 6'));
        $this->expectException(ValidationException::class);
        IdCardScan::run('qr', 'https://example.test/otro-codigo');
    }

    public function test_the_scanned_id_card_must_match_the_guardian_and_is_kept_as_evidence(): void
    {
        $url = $this->deliveryUrl();
        $base = ['recipient_type' => 'apoderado', 'recipient_id' => $this->guardianId, 'recipient_rut' => self::GUARDIAN_RUT];

        $this->post($url, $base + ['signature' => $this->png(), 'id_scan_format' => 'qr', 'id_scan_payload' => $this->qr('11111111-1')], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('id_scan_payload');
        $this->post($url, $base + ['signature' => $this->png(), 'id_scan_format' => 'qr', 'id_scan_payload' => 'texto cualquiera'], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('id_scan_payload');
        $this->post($url, $base + ['signature' => $this->png(), 'id_scan_format' => 'barras', 'id_scan_payload' => $this->qr('12345678-5')], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('id_scan_format');

        $payload = $this->qr('12345678-5');
        $id = $this->post($url, $base + ['signature' => $this->png(), 'id_scan_format' => 'qr', 'id_scan_payload' => $payload], ['Accept' => 'application/json'])
            ->assertCreated()->json('data.delivery_id');
        $delivery = Delivery::query()->findOrFail($id);
        $this->assertSame('qr', $delivery->id_scan_format);
        $this->assertSame(hash('sha256', $payload), $delivery->id_scan_sha256);
        $this->assertNotNull($delivery->id_scanned_at);
        $this->assertSame('qr', ActivityLog::query()->where('event', 'delivery.created')->latest('id')->first()->metadata['id_scan_format']);
        $this->getJson("/api/deliveries/$id/receipt")->assertOk()->assertJsonPath('data.id_scan.format', 'qr')->assertJsonPath('data.subsidiary', null);
    }

    public function test_subsidiary_pickup_requires_justification_a_valid_junta_and_the_representative_signature(): void
    {
        $url = $this->deliveryUrl();
        $this->postJson('/api/deliveries/lookup', ['code' => $this->registration->code])->assertOk()
            ->assertJsonPath('data.subsidiary_organizations.0.id', $this->junta->id);

        $this->post($url, $this->subsidiary(['subsidiary_justification' => 'Muy corta']), ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('subsidiary_justification');
        $this->post($url, $this->subsidiary(['recipient_id' => $this->guardianId]), ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('recipient_id');
        $this->post($url, $this->subsidiary(['representative_rut' => '11.111.111-2']), ['Accept' => 'application/json'])
            ->assertUnprocessable();
        $other = Sector::query()->create(['code' => 'M3-B', 'name' => 'Otro territorio M3']);
        foreach ([
            Organization::query()->create(['sector_id' => $other->id, 'name' => 'Junta lejana M3', 'type' => 'junta_vecinos', 'is_active' => true]),
            Organization::query()->create(['sector_id' => $this->sector->id, 'name' => 'Jardín M3', 'type' => 'jardin_infantil', 'is_active' => true]),
        ] as $organization) {
            $this->post($url, $this->subsidiary(['representative_organization_id' => $organization->id]), ['Accept' => 'application/json'])
                ->assertUnprocessable()->assertJsonValidationErrors('representative_organization_id');
        }
        $this->post($url, $this->subsidiary(['id_scan_format' => 'qr', 'id_scan_payload' => $this->qr('12345678-5')]), ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('id_scan_payload');
        $this->assertDatabaseCount('deliveries', 0);

        $id = $this->post($url, $this->subsidiary(['id_scan_format' => 'pdf417', 'id_scan_payload' => '111111111SINTETICO']), ['Accept' => 'application/json'])
            ->assertCreated()->json('data.delivery_id');
        $delivery = Delivery::query()->findOrFail($id);
        $this->assertSame('retiro_subsidiario', $delivery->recipient_type->value);
        $this->assertNull($delivery->receiver_guardian_id);
        $this->assertSame($this->junta->id, $delivery->representative_organization_id);
        $this->assertNotNull($delivery->representative_signed_at);
        $this->assertStringNotContainsString('11111111', (string) $delivery->getRawOriginal('representative_rut_ciphertext'));
        $this->assertTrue(ActivityLog::query()->where('event', 'delivery.subsidiary_pickup')->where('subject_id', $id)->exists());

        $receipt = $this->getJson("/api/deliveries/$id/receipt")->assertOk()
            ->assertJsonPath('data.recipient_type', 'retiro_subsidiario')
            ->assertJsonPath('data.recipient_name_snapshot', 'Representante Sintético')
            ->assertJsonPath('data.subsidiary.justification', self::JUSTIFICATION)
            ->assertJsonPath('data.subsidiary.organization', $this->junta->name)
            ->assertJsonPath('data.id_scan.format', 'pdf417');
        $this->assertStringNotContainsString('11.111.111', $receipt->getContent());
        // La entrega sigue siendo única por inscripción.
        $this->post($url, $this->subsidiary(), ['Accept' => 'application/json'])->assertUnprocessable();
    }

    public function test_a_guardian_without_run_can_register_and_the_child_is_delivered_through_subsidiary_pickup(): void
    {
        $admin = auth()->user();
        $guardian = app(GuardianRegistrationService::class)->findOrCreateForRegistration($admin, [
            'first_name' => 'Persona sin RUN', 'last_name' => 'Sintética', 'without_run' => true,
        ], false);
        $this->assertTrue($guardian->without_run);
        $this->assertNull($guardian->rut_hmac);
        // Sin RUN cada registro es independiente: no se reutiliza a otra persona por coincidencia de nombre.
        $this->assertNotSame($guardian->id, app(GuardianRegistrationService::class)->findOrCreateForRegistration($admin, [
            'first_name' => 'Persona sin RUN', 'last_name' => 'Sintética', 'without_run' => true,
        ], false)->id);

        $child = $this->registration->child;
        $child->guardians()->updateExistingPivot($this->guardianId, ['ended_at' => now()]);
        app(ChildGuardianService::class)->link($admin, $child, $guardian, ['relationship' => 'madre', 'authorized_to_collect' => true]);

        $this->postJson('/api/deliveries/lookup', ['code' => $this->registration->code])->assertOk()
            ->assertJsonPath('data.guardians.0.without_run', true);
        $this->post($this->deliveryUrl(), ['recipient_type' => 'apoderado', 'recipient_id' => $guardian->id, 'recipient_rut' => self::GUARDIAN_RUT, 'signature' => $this->png()], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('recipient');
        $this->post($this->deliveryUrl(), $this->subsidiary(), ['Accept' => 'application/json'])->assertCreated();
    }

    private function subsidiary(array $overrides = []): array
    {
        return array_replace([
            'recipient_type' => 'retiro_subsidiario', 'subsidiary_justification' => self::JUSTIFICATION,
            'representative_name' => 'Representante Sintético', 'representative_rut' => self::REPRESENTATIVE_RUT,
            'representative_organization_id' => $this->junta->id, 'signature' => $this->png(),
        ], $overrides);
    }

    private function deliveryUrl(): string
    {
        return '/api/campaign-registrations/'.$this->registration->id.'/deliveries';
    }

    private function qr(string $run): string
    {
        return 'https://portal.sidiv.registrocivil.cl/docstatus?RUN='.$run.'&type=CEDULA&serial=A000000000&mrz=000000000';
    }

    private function png(): UploadedFile
    {
        $bytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAwAAAAMCAYAAABWdVznAAAAXklEQVR4AZXBWw2AQAxFwcM1USX1UMn1UCVVAXxAQja8dmZZd0wQk8TBwvlDHDoLC+eLuOgsLJw3YtBZWDhPxI3OwsK5Ix50FhbOSLzoLCycK/Ghs7BwTuKHzuIkJm0jRRwU4VczAQAAAABJRU5ErkJggg==', true);

        return UploadedFile::fake()->createWithContent('firma.png', $bytes);
    }
}
