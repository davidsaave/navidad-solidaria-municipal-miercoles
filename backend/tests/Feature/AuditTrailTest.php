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

    public function test_actor_cannot_be_erased_while_the_user_exists(): void
    {
        app(ActivityLogger::class)->record('auth.password_changed', $this->admin, $this->admin);
        $log = ActivityLog::query()->latest('id')->firstOrFail();

        $this->assertThrows(fn () => DB::transaction(fn () => DB::table('activity_logs')->where('id', $log->id)->update(['actor_user_id' => null])), QueryException::class);
        $this->assertSame($this->admin->id, $log->fresh()->actor_user_id);
    }

    public function test_maintenance_mode_does_not_work_for_a_role_that_does_not_own_the_table(): void
    {
        app(ActivityLogger::class)->record('auth.password_changed', $this->admin, $this->admin);
        $log = ActivityLog::query()->latest('id')->firstOrFail();
        $role = 'nsm_audit_probe_'.bin2hex(random_bytes(4));
        try {
            DB::transaction(fn () => DB::statement("CREATE ROLE $role NOLOGIN"));
        } catch (QueryException) {
            $this->markTestSkipped('El usuario de pruebas no puede crear roles para simular el rol de la aplicación.');
        }
        DB::statement("GRANT SELECT, UPDATE, DELETE ON activity_logs TO $role");
        DB::statement("GRANT SELECT ON users TO $role");

        // El rol de la aplicación activa el mantenimiento por su cuenta: el disparador lo ignora.
        $tamper = fn () => DB::transaction(function () use ($role, $log): void {
            DB::statement("SET LOCAL ROLE $role");
            DB::statement("select set_config('nsm.audit_maintenance', 'on', true)");
            DB::table('activity_logs')->where('id', $log->id)->delete();
        });
        $this->assertThrows($tamper, QueryException::class);
        DB::statement('RESET ROLE');
        $this->assertNotNull($log->fresh());
    }

    public function test_voiding_deliveries_needs_its_own_permission_not_audit_access(): void
    {
        $supervisor = User::factory()->create();
        $supervisor->assignRole(RoleNames::SUPERVISOR);
        $this->assertTrue($supervisor->can('audit.view'));
        $this->assertFalse($supervisor->can('deliveries.void'));
        $this->assertTrue($this->admin->can('deliveries.void'));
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
