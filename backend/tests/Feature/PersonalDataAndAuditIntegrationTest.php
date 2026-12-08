<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Child;
use App\Models\Supplier;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\ChildGuardianService;
use App\Services\ChildRegistrationService;
use App\Services\GuardianRegistrationService;
use App\Services\RutProtectionService;
use App\Services\SupplierRegistrationService;
use App\Support\RoleNames;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PersonalDataAndAuditIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private User $administrator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeader('Origin', 'http://localhost:5173');
        $this->seed(RolePermissionSeeder::class);
        $this->administrator = User::factory()->create();
        $this->administrator->assignRole(RoleNames::ADMINISTRATOR);
    }

    public function test_child_rut_is_validated_encrypted_and_searchable_by_hmac(): void
    {
        $child = app(ChildRegistrationService::class)->create($this->administrator, [
            'first_name' => 'Camila', 'last_name' => 'Rojas', 'birth_date' => '2020-03-12', 'rut' => '12.345.678-5',
        ]);
        $protection = app(RutProtectionService::class);

        $this->assertSame('123456785', $protection->decrypt($child->rut_ciphertext));
        $this->assertSame($protection->lookupHash('12345678-5'), $child->rut_hmac);
        $this->assertNotSame('123456785', $child->rut_ciphertext);
        $this->assertArrayNotHasKey('rut_ciphertext', $child->toArray());
        $this->assertDatabaseHas('children', ['id' => $child->id, 'rut_hmac' => $child->rut_hmac]);

        try {
            app(ChildRegistrationService::class)->create($this->administrator, [
                'first_name' => 'Otra', 'last_name' => 'Persona', 'birth_date' => '2020-03-12', 'rut' => '12.345.678-4',
            ]);
            $this->fail('El servicio debe rechazar el dígito verificador inválido.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('rut', $exception->errors());
        }
    }

    public function test_possible_duplicates_are_normalized_and_require_human_review(): void
    {
        $service = app(ChildRegistrationService::class);
        $first = $service->create($this->administrator, [
            'first_name' => 'José  Luis', 'last_name' => 'Pérez', 'second_last_name' => 'Díaz', 'birth_date' => '2019-05-20',
        ]);
        $second = $service->create($this->administrator, [
            'first_name' => 'JOSE LUIS', 'last_name' => 'Perez', 'second_last_name' => 'Diaz', 'birth_date' => '2019-05-20',
        ]);

        $this->assertSame('pendiente', $first->fresh()->duplicate_review_status);
        $this->assertSame('pendiente', $second->duplicate_review_status);
        $resolved = $service->resolvePossibleDuplicate($this->administrator, $second, 'no_duplicado');
        $this->assertSame('no_duplicado', $resolved->duplicate_review_status);
        $this->assertSame($this->administrator->id, $resolved->duplicate_reviewed_by);
    }

    public function test_guardian_rut_is_required_encrypted_and_searchable_and_history_is_not_reopened(): void
    {
        $service = app(GuardianRegistrationService::class);
        $guardian = $service->create($this->administrator, [
            'first_name' => 'María', 'last_name' => 'Rojas', 'rut' => '12.345.678-5', 'phone' => '+56912345678',
        ]);

        $this->assertSame('123456785', app(RutProtectionService::class)->decrypt($guardian->rut_ciphertext));
        $this->assertSame($guardian->id, $service->findByRut('12345678-5')?->id);
        $this->assertArrayNotHasKey('rut_ciphertext', $guardian->toArray());

        $child = Child::query()->create([
            'first_name' => 'Benjamín', 'last_name' => 'Rojas', 'birth_date' => '2020-01-01',
            'status' => 'active', 'duplicate_review_status' => 'no_aplica',
        ]);
        $links = app(ChildGuardianService::class);
        $links->link($this->administrator, $child, $guardian, ['relationship' => 'madre', 'authorized_to_collect' => true]);
        $closed = \DB::table('child_guardians')->where('child_id', $child->id)->first();
        $links->end($this->administrator, $child, $guardian);
        $historical = \DB::table('child_guardians')->where('id', $closed->id)->first();
        $closedAt = $historical->ended_at;
        $links->link($this->administrator, $child, $guardian, ['relationship' => 'madre', 'authorized_to_collect' => true]);

        $this->assertDatabaseCount('child_guardians', 2);
        $this->assertSame($closedAt, \DB::table('child_guardians')->where('id', $closed->id)->value('ended_at'));
        $this->assertNotNull(\DB::table('child_guardians')->where('child_id', $child->id)->whereNull('ended_at')->value('id'));
    }

    public function test_supplier_rut_and_contact_details_are_protected_and_searchable(): void
    {
        $supplier = app(SupplierRegistrationService::class)->create($this->administrator, [
            'legal_name' => 'Proveedor de prueba', 'rut' => '12.345.678-5',
            'contact_email' => 'contact@example.test', 'contact_phone' => '+56912345678',
        ]);

        $protection = app(RutProtectionService::class);
        $this->assertSame('123456785', $protection->decrypt($supplier->rut_ciphertext));
        $this->assertSame($supplier->id, app(SupplierRegistrationService::class)->findByRut('12345678-5')?->id);
        $this->assertNotSame('contact@example.test', $supplier->contact_email_ciphertext);
        $this->assertArrayNotHasKey('rut_ciphertext', $supplier->toArray());
        $this->assertNotContains('rut_ciphertext', (new Supplier)->getFillable());
    }

    public function test_audit_metadata_and_http_response_exclude_free_text_and_sensitive_values(): void
    {
        app(ActivityLogger::class)->record('delivery.voided', $this->administrator, $this->administrator, [
            'approved_by' => 999,
            'reason' => 'RUT 12.345.678-5, code 123456, bearer secret-token',
            'rut' => '12.345.678-5', 'token' => 'secret-token', 'signature' => 'base64-content',
        ]);

        $log = ActivityLog::query()->firstOrFail();
        $this->assertSame(['approved_by' => 999], $log->metadata);

        $this->loginAs($this->administrator);
        // El inicio de sesión también queda auditado; se filtra el evento que se está comprobando.
        $response = $this->getJson('/api/audit-logs?event=delivery.voided')->assertOk();
        $response->assertJsonPath('data.0.metadata.approved_by', 999)
            ->assertJsonMissingPath('data.0.metadata.reason')
            ->assertJsonMissingPath('data.0.metadata.rut')
            ->assertJsonMissingPath('data.0.metadata.token')
            ->assertJsonMissingPath('data.0.metadata.signature')
            ->assertJsonMissingPath('data.0.actor.email');
        $this->assertStringNotContainsString('secret-token', $response->getContent());
        $this->assertStringNotContainsString('contact@example.test', $response->getContent());
    }

    private function loginAs(User $user): void
    {
        $user->forceFill(['password' => 'TestPassword123'])->save();
        $response = $this->postJson('/api/login', ['email' => $user->email, 'password' => 'TestPassword123'])->assertOk();
        $cookie = $response->getCookie(config('session.cookie'), false);
        $this->assertNotNull($cookie);
        $this->withCookie($cookie->getName(), $cookie->getValue());
    }
}
