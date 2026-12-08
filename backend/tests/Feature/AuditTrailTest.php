<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Support\RoleNames;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

/** CR-08: registro de auditoría inmutable y consulta de operaciones críticas. */
class AuditTrailTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->admin = User::factory()->create();
        $this->admin->assignRole(RoleNames::ADMINISTRATOR);
    }

    public function test_audit_records_cannot_be_changed_or_deleted(): void
    {
        app(ActivityLogger::class)->record('user.created', $this->admin, $this->admin, ['roles' => ['Administrador'], 'active' => true]);
        $log = ActivityLog::query()->latest('id')->firstOrFail();

        $this->assertThrows(fn () => $log->update(['event' => 'auth.logout']), LogicException::class);
        $this->assertThrows(fn () => $log->delete(), LogicException::class);

        foreach ([
            fn () => DB::table('activity_logs')->where('id', $log->id)->update(['event' => 'auth.logout']),
            fn () => DB::table('activity_logs')->where('id', $log->id)->update(['metadata' => json_encode(['active' => false])]),
            fn () => DB::table('activity_logs')->where('id', $log->id)->delete(),
            fn () => DB::statement('TRUNCATE activity_logs'),
        ] as $tamper) {
            // Cada intento va en su propio punto de guardado para que el error no aborte la transacción de la prueba.
            $this->assertThrows(fn () => DB::transaction($tamper), QueryException::class);
        }
        $this->assertSame('user.created', $log->fresh()->event);
    }

    public function test_deleting_a_user_keeps_its_audit_records_without_the_actor(): void
    {
        $user = User::factory()->create();
        app(ActivityLogger::class)->record('auth.password_changed', $user, $user);
        $log = ActivityLog::query()->latest('id')->firstOrFail();

        $user->delete();

        $kept = $log->fresh();
        $this->assertNull($kept->actor_user_id);
        $this->assertSame('auth.password_changed', $kept->event);
    }

    public function test_audit_page_lists_critical_operations_with_labels_and_only_for_authorized_roles(): void
    {
        $logger = app(ActivityLogger::class);
        $logger->record('auth.login_succeeded', $this->admin);
        $logger->record('role.created', $this->admin, null, ['name' => 'Supervisor territorial', 'permissions' => ['reports.view']]);
        $logger->record('delivery.subsidiary_pickup', $this->admin, null, ['registration_id' => 7, 'organization_id' => 3]);

        $this->actingAs($this->admin);
        $this->getJson('/api/audit-logs?critical=1&per_page=100')->assertOk()
            ->assertJsonPath('data.0.label', 'Retiro subsidiario')
            ->assertJsonPath('data.0.critical', true)
            ->assertJsonPath('data.1.label', 'Creación de rol')
            ->assertJsonMissing(['event' => 'auth.login_succeeded']);
        $this->getJson('/api/audit-logs?event=auth.login_succeeded')->assertOk()
            ->assertJsonPath('data.0.critical', false)->assertJsonPath('data.0.label', 'Inicio de sesión');
        $today = now('America/Santiago')->toDateString();
        $this->getJson("/api/audit-logs?critical=1&from=$today&to=$today")->assertOk()->assertJsonPath('total', 2);
        $this->getJson('/api/audit-logs?from=2026-12-10&to=2026-12-01')->assertUnprocessable();
        $this->getJson('/api/audit-logs/events')->assertOk()->assertJsonFragment(['event' => 'municipal_review.decided', 'critical' => true]);

        // No hay rutas para modificar la auditoría.
        $this->deleteJson('/api/audit-logs')->assertStatus(405);
        $this->patchJson('/api/audit-logs')->assertStatus(405);

        foreach ([RoleNames::MANAGER, RoleNames::DELIVERER] as $role) {
            $operator = User::factory()->create();
            $operator->assignRole($role);
            $this->actingAs($operator)->getJson('/api/audit-logs')->assertForbidden();
        }
    }
}
