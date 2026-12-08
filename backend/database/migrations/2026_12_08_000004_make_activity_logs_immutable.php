<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // CR-08: el registro de auditoría solo admite inserciones. La única actualización permitida es la que hace
        // la clave foránea al eliminar un usuario (deja el actor en NULL sin tocar el resto del registro).
        // El mantenimiento excepcional exige activar a propósito nsm.audit_maintenance en la sesión de base de datos.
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
            CREATE TRIGGER activity_logs_immutable BEFORE UPDATE OR DELETE ON activity_logs
                FOR EACH ROW EXECUTE FUNCTION protect_activity_logs();
            CREATE TRIGGER activity_logs_no_truncate BEFORE TRUNCATE ON activity_logs
                FOR EACH STATEMENT EXECUTE FUNCTION protect_activity_logs();
            CREATE INDEX activity_logs_created_at_index ON activity_logs (created_at DESC, id DESC);
            SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP INDEX IF EXISTS activity_logs_created_at_index;
            DROP TRIGGER IF EXISTS activity_logs_no_truncate ON activity_logs;
            DROP TRIGGER IF EXISTS activity_logs_immutable ON activity_logs;
            DROP FUNCTION IF EXISTS protect_activity_logs();
            SQL);
    }
};
