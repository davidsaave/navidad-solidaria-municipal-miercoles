-- Migraciones de los cambios CR-01 a CR-09 para la base de Supabase.
-- Equivale a `php artisan migrate` con los archivos 2026_12_08_000001 a 000004.
-- Ejecutar completo en el SQL Editor del panel de Supabase (rol postgres, dueño de las tablas).
-- Todo va en una transacción: si algo falla, no queda ningún cambio a medias.

BEGIN;

-- Si ya se aplicó, se detiene sin tocar nada.
DO $$
BEGIN
    IF EXISTS (SELECT 1 FROM migrations WHERE migration LIKE '2026_12_08_00000%') THEN
        RAISE EXCEPTION 'Las migraciones de CR-01 a CR-09 ya están aplicadas.';
    END IF;
END $$;

-- 2026_12_08_000001: cambio obligatorio de contraseña (CR-02). Las cuentas existentes no quedan obligadas.
ALTER TABLE users ADD COLUMN must_change_password boolean NOT NULL DEFAULT false;

-- 2026_12_08_000002: documento RUT o IPE (CR-04) y duplicidad justificada (CR-05).
ALTER TABLE children ADD COLUMN document_type varchar(3) NULL;
UPDATE children SET document_type = 'rut' WHERE rut_hmac IS NOT NULL;
ALTER TABLE children ADD CONSTRAINT children_document_type_check CHECK (document_type IN ('rut', 'ipe'));
ALTER TABLE children ADD CONSTRAINT children_document_pair_check CHECK ((document_type IS NULL) = (rut_hmac IS NULL));
DROP INDEX IF EXISTS children_rut_hmac_unique;
CREATE INDEX children_document_hmac_index ON children (rut_hmac) WHERE rut_hmac IS NOT NULL;
ALTER TABLE campaign_registrations ADD COLUMN duplicate_justification text NULL;
ALTER TABLE campaign_registrations ADD CONSTRAINT registration_duplicate_justification_check
    CHECK (duplicate_justification IS NULL OR length(btrim(duplicate_justification)) >= 15);

-- 2026_12_08_000003: retiro subsidiario (CR-07) y lectura de cédula (CR-06).
ALTER TABLE deliveries ADD COLUMN subsidiary_justification text NULL;
ALTER TABLE deliveries ADD COLUMN representative_name varchar(200) NULL;
ALTER TABLE deliveries ADD COLUMN representative_rut_ciphertext text NULL;
ALTER TABLE deliveries ADD COLUMN representative_rut_hmac char(64) NULL;
ALTER TABLE deliveries ADD COLUMN representative_organization_id bigint NULL;
ALTER TABLE deliveries ADD CONSTRAINT deliveries_representative_organization_id_foreign
    FOREIGN KEY (representative_organization_id) REFERENCES organizations (id) ON DELETE RESTRICT;
ALTER TABLE deliveries ADD COLUMN representative_signed_at timestamp(0) with time zone NULL;
ALTER TABLE deliveries ADD COLUMN id_scan_format varchar(10) NULL;
ALTER TABLE deliveries ADD COLUMN id_scan_sha256 char(64) NULL;
ALTER TABLE deliveries ADD COLUMN id_scanned_at timestamp(0) with time zone NULL;
CREATE INDEX deliveries_representative_organization_id_index ON deliveries (representative_organization_id);
ALTER TABLE deliveries DROP CONSTRAINT deliveries_recipient_type_check;
ALTER TABLE deliveries ADD CONSTRAINT deliveries_recipient_type_check
    CHECK (recipient_type IN ('apoderado', 'tercero_autorizado', 'retiro_subsidiario'));
ALTER TABLE delivery_receipts DROP CONSTRAINT delivery_receipts_recipient_type_check;
ALTER TABLE delivery_receipts ADD CONSTRAINT delivery_receipts_recipient_type_check
    CHECK (recipient_type IN ('apoderado', 'tercero_autorizado', 'retiro_subsidiario'));
ALTER TABLE deliveries DROP CONSTRAINT deliveries_recipient_fields_check;
ALTER TABLE deliveries ADD CONSTRAINT deliveries_recipient_fields_check CHECK (
    (recipient_type = 'apoderado' AND receiver_guardian_id IS NOT NULL AND receiver_guardian_link_id IS NOT NULL AND delivery_authorization_id IS NULL)
    OR (recipient_type = 'tercero_autorizado' AND receiver_guardian_id IS NULL AND receiver_guardian_link_id IS NULL AND delivery_authorization_id IS NOT NULL)
    OR (recipient_type = 'retiro_subsidiario' AND receiver_guardian_id IS NULL AND receiver_guardian_link_id IS NULL AND delivery_authorization_id IS NULL)
);
ALTER TABLE deliveries ADD CONSTRAINT deliveries_subsidiary_fields_check CHECK (
    (recipient_type = 'retiro_subsidiario' AND subsidiary_justification IS NOT NULL AND length(btrim(subsidiary_justification)) >= 15
        AND representative_name IS NOT NULL AND length(btrim(representative_name)) > 0
        AND representative_rut_ciphertext IS NOT NULL AND representative_rut_hmac IS NOT NULL
        AND representative_organization_id IS NOT NULL AND representative_signed_at IS NOT NULL)
    OR (recipient_type <> 'retiro_subsidiario' AND subsidiary_justification IS NULL AND representative_name IS NULL
        AND representative_rut_ciphertext IS NULL AND representative_rut_hmac IS NULL
        AND representative_organization_id IS NULL AND representative_signed_at IS NULL)
);
ALTER TABLE deliveries ADD CONSTRAINT deliveries_id_scan_check CHECK (
    (id_scan_format IS NULL AND id_scan_sha256 IS NULL AND id_scanned_at IS NULL)
    OR (id_scan_format IN ('qr', 'pdf417') AND id_scan_sha256 ~ '^[0-9a-f]{64}$' AND id_scanned_at IS NOT NULL)
);

-- 2026_12_08_000004: registro de auditoría inmutable (CR-08).
CREATE OR REPLACE FUNCTION protect_activity_logs() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF coalesce(current_setting('nsm.audit_maintenance', true), '') = 'on' THEN
        IF TG_OP = 'DELETE' THEN RETURN OLD; ELSIF TG_OP = 'UPDATE' THEN RETURN NEW; END IF;
        RETURN NULL;
    END IF;
    -- Al borrar un usuario, la clave foránea deja el actor en NULL; es el único cambio permitido.
    IF TG_OP = 'UPDATE' THEN
        IF OLD.actor_user_id IS NOT NULL AND NEW.actor_user_id IS NULL AND NEW.id = OLD.id AND NEW.event = OLD.event
            AND NEW.subject_type IS NOT DISTINCT FROM OLD.subject_type AND NEW.subject_id IS NOT DISTINCT FROM OLD.subject_id
            AND NEW.metadata::text IS NOT DISTINCT FROM OLD.metadata::text AND NEW.created_at = OLD.created_at THEN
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

-- Historial de Laravel, para que `migrate:status` las muestre como aplicadas.
INSERT INTO migrations (migration, batch)
SELECT name, (SELECT coalesce(max(batch), 0) + 1 FROM migrations)
FROM (VALUES
    ('2026_12_08_000001_add_must_change_password_to_users_table'),
    ('2026_12_08_000002_add_child_documents_and_duplicate_justification'),
    ('2026_12_08_000003_add_subsidiary_pickup_and_id_scan_to_deliveries'),
    ('2026_12_08_000004_make_activity_logs_immutable')
) AS pending(name);

COMMIT;
