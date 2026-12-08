-- Complemento de CR-01, CR-03 y CR-07 para la base de Supabase.
-- Equivale a `php artisan migrate` con 2026_12_08_000005 y 2026_12_08_000006.
-- Ejecutar DESPUÉS de deploy/supabase-migraciones-cr01-cr09.sql, completo, en el SQL Editor (rol postgres).
-- Todo va en una transacción: si algo falla, no queda ningún cambio a medias.

BEGIN;

DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM migrations WHERE migration = '2026_12_08_000004_make_activity_logs_immutable') THEN
        RAISE EXCEPTION 'Primero aplica deploy/supabase-migraciones-cr01-cr09.sql.';
    END IF;
    IF EXISTS (SELECT 1 FROM migrations WHERE migration IN ('2026_12_08_000005_add_rbac_scope_permissions', '2026_12_08_000006_allow_guardians_without_run')) THEN
        RAISE EXCEPTION 'El complemento ya está aplicado.';
    END IF;
END $$;

-- 2026_12_08_000005: permisos que reemplazan las comprobaciones fijas de rol (CR-03) y rol Supervisor (CR-01).
INSERT INTO permissions (name, guard_name, created_at, updated_at)
SELECT name, 'web', now(), now()
FROM (VALUES ('reports.municipal'), ('toys.catalog.manage'), ('organizations.manage'), ('campaign_registrations.review'),
             ('scope.organization'), ('scope.delivery_point')) AS p(name)
ON CONFLICT DO NOTHING;

INSERT INTO role_has_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM (VALUES
    ('Administrador', 'reports.municipal'), ('Administrador', 'toys.catalog.manage'),
    ('Administrador', 'organizations.manage'), ('Administrador', 'campaign_registrations.review'),
    ('Encargado', 'scope.organization'), ('Entregador', 'scope.delivery_point')
) AS g(role_name, permission_name)
JOIN roles r ON r.name = g.role_name AND r.guard_name = 'web'
JOIN permissions p ON p.name = g.permission_name AND p.guard_name = 'web'
ON CONFLICT DO NOTHING;

INSERT INTO roles (name, guard_name, created_at, updated_at) VALUES ('Supervisor', 'web', now(), now()) ON CONFLICT DO NOTHING;
INSERT INTO role_has_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM roles r
JOIN permissions p ON p.guard_name = 'web' AND p.name IN (
    'users.view', 'users.create', 'users.update', 'organizations.manage',
    'children.view', 'children.directory.view', 'children.create', 'children.update',
    'campaigns.view', 'sectors.view', 'delivery_points.view',
    'campaign_registrations.view', 'campaign_registrations.create', 'inventory.manage',
    'deliveries.register', 'deliveries.evidence.upload',
    'deliveries.receipts.view_own', 'deliveries.evidence.download_own', 'deliveries.evidence.upload_own',
    'reports.view', 'audit.view')
WHERE r.name = 'Supervisor' AND r.guard_name = 'web'
ON CONFLICT DO NOTHING;

-- 2026_12_08_000006: adulto responsable sin RUN (CR-07).
ALTER TABLE guardians ADD COLUMN without_run boolean NOT NULL DEFAULT false;
ALTER TABLE guardians ALTER COLUMN rut_ciphertext DROP NOT NULL;
ALTER TABLE guardians ALTER COLUMN rut_hmac DROP NOT NULL;
ALTER TABLE guardians ADD CONSTRAINT guardians_run_presence_check
    CHECK (without_run = (rut_hmac IS NULL) AND (rut_hmac IS NULL) = (rut_ciphertext IS NULL));

INSERT INTO migrations (migration, batch)
SELECT name, (SELECT coalesce(max(batch), 0) + 1 FROM migrations)
FROM (VALUES
    ('2026_12_08_000005_add_rbac_scope_permissions'),
    ('2026_12_08_000006_allow_guardians_without_run')
) AS pending(name);

COMMIT;

-- La caché de permisos de Spatie vive en el backend: tras aplicar, reinicia el servicio o ejecuta
-- `php artisan permission:cache-reset` en Render.
