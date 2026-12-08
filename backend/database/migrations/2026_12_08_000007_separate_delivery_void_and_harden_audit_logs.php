<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Anular entregas deja de depender de ver la auditoría (deliveries.void) y la auditoría
 * se endurece en la base de datos (CR-08):
 * - el modo de mantenimiento solo vale para el dueño de la tabla, no para el rol de la aplicación;
 * - el actor solo puede quedar en NULL cuando su usuario ya no existe (borrado con la clave foránea).
 */
return new class extends Migration
{
    private const VOID_ROLES = ['Administrador', 'Coordinador'];

    public function up(): void
    {
        DB::transaction(function (): void {
            DB::table('permissions')->insertOrIgnore(['name' => 'deliveries.void', 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()]);
            $permission = DB::table('permissions')->where(['name' => 'deliveries.void', 'guard_name' => 'web'])->value('id');
            foreach (DB::table('roles')->where('guard_name', 'web')->whereIn('name', self::VOID_ROLES)->pluck('id') as $role) {
                DB::table('role_has_permissions')->insertOrIgnore(['role_id' => $role, 'permission_id' => $permission]);
            }
        });
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION protect_activity_logs() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF coalesce(current_setting('nsm.audit_maintenance', true), '') = 'on'
                    AND pg_has_role(current_user, (SELECT relowner FROM pg_class WHERE oid = TG_RELID), 'MEMBER') THEN
                    IF TG_OP = 'DELETE' THEN
                        RETURN OLD;
                    ELSIF TG_OP = 'UPDATE' THEN
                        RETURN NEW;
                    END IF;
                    RETURN NULL;
                END IF;
                IF TG_OP = 'UPDATE' THEN
                    IF OLD.actor_user_id IS NOT NULL AND NEW.actor_user_id IS NULL
                        AND NOT EXISTS (SELECT 1 FROM users WHERE id = OLD.actor_user_id)
                        AND NEW.id = OLD.id AND NEW.event = OLD.event
                        AND NEW.subject_type IS NOT DISTINCT FROM OLD.subject_type
                        AND NEW.subject_id IS NOT DISTINCT FROM OLD.subject_id
                        AND NEW.metadata::text IS NOT DISTINCT FROM OLD.metadata::text
                        AND NEW.created_at = OLD.created_at THEN
                        RETURN NEW;
                    END IF;
                END IF;
                RAISE EXCEPTION 'El registro de auditoría es inmutable.' USING ERRCODE = 'insufficient_privilege';
            END;
            $$;
            SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION protect_activity_logs() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF coalesce(current_setting('nsm.audit_maintenance', true), '') = 'on' THEN
                    IF TG_OP = 'DELETE' THEN
                        RETURN OLD;
                    ELSIF TG_OP = 'UPDATE' THEN
                        RETURN NEW;
                    END IF;
                    RETURN NULL;
                END IF;
                IF TG_OP = 'UPDATE' THEN
                    IF OLD.actor_user_id IS NOT NULL AND NEW.actor_user_id IS NULL
                        AND NEW.id = OLD.id AND NEW.event = OLD.event
                        AND NEW.subject_type IS NOT DISTINCT FROM OLD.subject_type
                        AND NEW.subject_id IS NOT DISTINCT FROM OLD.subject_id
                        AND NEW.metadata::text IS NOT DISTINCT FROM OLD.metadata::text
                        AND NEW.created_at = OLD.created_at THEN
                        RETURN NEW;
                    END IF;
                END IF;
                RAISE EXCEPTION 'El registro de auditoría es inmutable.' USING ERRCODE = 'insufficient_privilege';
            END;
            $$;
            SQL);

        DB::transaction(function (): void {
            $ids = DB::table('permissions')->where(['name' => 'deliveries.void', 'guard_name' => 'web'])->pluck('id');
            DB::table('role_has_permissions')->whereIn('permission_id', $ids)->delete();
            DB::table('model_has_permissions')->whereIn('permission_id', $ids)->delete();
            DB::table('permissions')->whereIn('id', $ids)->delete();
        });
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
