<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('registration_rejection_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('campaign_registration_id')->constrained()->restrictOnDelete();
            $table->foreignId('requester_id')->constrained('users')->restrictOnDelete();
            $table->text('reason');
            $table->string('status', 10)->default('pendiente');
            $table->timestampTz('requested_at')->useCurrent();
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('resolved_at')->nullable();
            $table->text('justification')->nullable();
            $table->index(['campaign_registration_id', 'id'], 'rejection_registration_history_idx');
            $table->index(['requester_id', 'id'], 'rejection_requester_history_idx');
            $table->index(['status', 'id'], 'rejection_status_queue_idx');
            $table->index('reviewer_id', 'rejection_reviewer_idx');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE registration_rejection_requests
                ADD CONSTRAINT rejection_reason_present CHECK (btrim(reason) <> ''),
                ADD CONSTRAINT rejection_decision_integrity CHECK (
                    (status = 'pendiente' AND reviewer_id IS NULL AND resolved_at IS NULL AND justification IS NULL)
                    OR (status IN ('aprobada', 'denegada')
                        AND reviewer_id IS NOT NULL AND reviewer_id <> requester_id
                        AND resolved_at IS NOT NULL AND resolved_at >= requested_at
                        AND justification IS NOT NULL AND btrim(justification) <> '')
                )
            SQL);

        DB::statement("CREATE UNIQUE INDEX rejection_one_pending_idx ON registration_rejection_requests (campaign_registration_id) WHERE status = 'pendiente'");

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION preserve_registration_rejection_history() RETURNS trigger
            LANGUAGE plpgsql AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    RAISE EXCEPTION 'Rejection requests must be retained' USING ERRCODE = '23514';
                END IF;
                IF OLD.status <> 'pendiente' OR NEW.status = 'pendiente'
                    OR (NEW.id, NEW.campaign_registration_id, NEW.requester_id, NEW.reason, NEW.requested_at)
                        IS DISTINCT FROM (OLD.id, OLD.campaign_registration_id, OLD.requester_id, OLD.reason, OLD.requested_at) THEN
                    RAISE EXCEPTION 'Only pending requests can be resolved' USING ERRCODE = '23514';
                END IF;
                RETURN NEW;
            END;
            $$;

            CREATE TRIGGER preserve_registration_rejection_history
            BEFORE UPDATE OR DELETE ON registration_rejection_requests
            FOR EACH ROW EXECUTE FUNCTION preserve_registration_rejection_history();
            SQL);

        $role = DB::table('roles')->where(['name' => 'Administrador', 'guard_name' => 'web'])->lockForUpdate()->value('id');
        foreach ($this->permissionNames() as $name) {
            DB::table('permissions')->insertOrIgnore(['name' => $name, 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()]);
            if ($role !== null) {
                $permission = DB::table('permissions')->where(['name' => $name, 'guard_name' => 'web'])->value('id');
                DB::table('role_has_permissions')->insertOrIgnore(['role_id' => $role, 'permission_id' => $permission]);
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        DB::statement('LOCK TABLE registration_rejection_requests IN ACCESS EXCLUSIVE MODE');
        if (DB::table('registration_rejection_requests')->exists()) {
            throw new RuntimeException('El historial de solicitudes de rechazo debe conservarse.');
        }

        Schema::dropIfExists('registration_rejection_requests');
        DB::statement('DROP FUNCTION preserve_registration_rejection_history()');
        DB::table('permissions')->where('guard_name', 'web')->whereIn('name', $this->permissionNames())->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function permissionNames(): array
    {
        return ['campaign_registrations.rejection.request', 'campaign_registrations.rejection.review'];
    }
};
