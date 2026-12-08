-- Permiso propio para anular entregas y auditoría endurecida (CR-08), para la base de Supabase.
-- Equivale a `php artisan migrate` con 2026_12_08_000007.
-- Ejecutar DESPUÉS de deploy/supabase-migraciones-cr03-cr07-complemento.sql, completo, en el SQL Editor (rol postgres).
-- Todo va en una transacción: si algo falla, no queda ningún cambio a medias.

BEGIN;

DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM migrations WHERE migration = '2026_12_08_000006_allow_guardians_without_run') THEN
        RAISE EXCEPTION 'Primero aplica deploy/supabase-migraciones-cr03-cr07-complemento.sql.';
    END IF;
    IF EXISTS (SELECT 1 FROM migrations WHERE migration = '2026_12_08_000007_separate_delivery_void_and_harden_audit_logs') THEN
        RAISE EXCEPTION 'Este script ya está aplicado.';
    END IF;
END $$;

-- Anular entregas deja de depender de ver la auditoría. Solo Administrador y Coordinador lo reciben.
INSERT INTO permissions (name, guard_name, created_at, updated_at)
VALUES ('deliveries.void', 'web', now(), now())
ON CONFLICT DO NOTHING;

INSERT INTO role_has_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM roles r
JOIN permissions p ON p.name = 'deliveries.void' AND p.guard_name = 'web'
WHERE r.guard_name = 'web' AND r.name IN ('Administrador', 'Coordinador')
ON CONFLICT DO NOTHING;

-- El modo de mantenimiento solo vale para el dueño de la tabla, y el actor solo queda en NULL
-- cuando su usuario ya no existe.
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

-- Defensa adicional: el rol con que se conecta la aplicación ya no puede modificar ni borrar la auditoría.
-- El borrado de un usuario sigue dejando el actor en NULL, porque esa acción la ejecuta el dueño de la tabla.
DO $$
BEGIN
    IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'nsm_academica_runtime') THEN
        REVOKE UPDATE, DELETE, TRUNCATE ON activity_logs FROM nsm_academica_runtime;
    END IF;
END $$;

INSERT INTO migrations (migration, batch)
SELECT '2026_12_08_000007_separate_delivery_void_and_harden_audit_logs', coalesce(max(batch), 0) + 1
FROM migrations;

COMMIT;

-- La caché de permisos de Spatie vive en el backend: tras aplicar, reinicia el servicio o ejecuta
-- `php artisan permission:cache-reset` en Render.
