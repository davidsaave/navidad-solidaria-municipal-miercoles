<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // CR-07: retiro subsidiario. Retira el representante de la junta de vecinos, que firma y queda identificado.
        Schema::table('deliveries', function (Blueprint $table): void {
            $table->text('subsidiary_justification')->nullable();
            $table->string('representative_name', 200)->nullable();
            $table->text('representative_rut_ciphertext')->nullable();
            $table->char('representative_rut_hmac', 64)->nullable();
            $table->foreignId('representative_organization_id')->nullable()->constrained('organizations')->restrictOnDelete();
            $table->timestampTz('representative_signed_at')->nullable();
            // CR-06: evidencia del escaneo de la cédula del adulto. Solo se guarda el formato y una huella del contenido.
            $table->string('id_scan_format', 10)->nullable();
            $table->char('id_scan_sha256', 64)->nullable();
            $table->timestampTz('id_scanned_at')->nullable();
            $table->index('representative_organization_id');
        });

        foreach (['deliveries', 'delivery_receipts'] as $table) {
            DB::statement("ALTER TABLE $table DROP CONSTRAINT {$table}_recipient_type_check");
            DB::statement("ALTER TABLE $table ADD CONSTRAINT {$table}_recipient_type_check CHECK (recipient_type IN ('apoderado', 'tercero_autorizado', 'retiro_subsidiario'))");
        }

        DB::statement('ALTER TABLE deliveries DROP CONSTRAINT deliveries_recipient_fields_check');
        DB::statement("ALTER TABLE deliveries ADD CONSTRAINT deliveries_recipient_fields_check CHECK (
            (recipient_type = 'apoderado' AND receiver_guardian_id IS NOT NULL AND receiver_guardian_link_id IS NOT NULL AND delivery_authorization_id IS NULL)
            OR (recipient_type = 'tercero_autorizado' AND receiver_guardian_id IS NULL AND receiver_guardian_link_id IS NULL AND delivery_authorization_id IS NOT NULL)
            OR (recipient_type = 'retiro_subsidiario' AND receiver_guardian_id IS NULL AND receiver_guardian_link_id IS NULL AND delivery_authorization_id IS NULL)
        )");
        DB::statement("ALTER TABLE deliveries ADD CONSTRAINT deliveries_subsidiary_fields_check CHECK (
            (recipient_type = 'retiro_subsidiario'
                AND subsidiary_justification IS NOT NULL AND length(btrim(subsidiary_justification)) >= 15
                AND representative_name IS NOT NULL AND length(btrim(representative_name)) > 0
                AND representative_rut_ciphertext IS NOT NULL AND representative_rut_hmac IS NOT NULL
                AND representative_organization_id IS NOT NULL AND representative_signed_at IS NOT NULL)
            OR (recipient_type <> 'retiro_subsidiario'
                AND subsidiary_justification IS NULL AND representative_name IS NULL AND representative_rut_ciphertext IS NULL
                AND representative_rut_hmac IS NULL AND representative_organization_id IS NULL AND representative_signed_at IS NULL)
        )");
        DB::statement("ALTER TABLE deliveries ADD CONSTRAINT deliveries_id_scan_check CHECK (
            (id_scan_format IS NULL AND id_scan_sha256 IS NULL AND id_scanned_at IS NULL)
            OR (id_scan_format IN ('qr', 'pdf417') AND id_scan_sha256 ~ '^[0-9a-f]{64}$' AND id_scanned_at IS NOT NULL)
        )");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE deliveries DROP CONSTRAINT deliveries_id_scan_check');
        DB::statement('ALTER TABLE deliveries DROP CONSTRAINT deliveries_subsidiary_fields_check');
        DB::statement('ALTER TABLE deliveries DROP CONSTRAINT deliveries_recipient_fields_check');
        DB::statement("ALTER TABLE deliveries ADD CONSTRAINT deliveries_recipient_fields_check CHECK ((recipient_type = 'apoderado' AND receiver_guardian_id IS NOT NULL AND receiver_guardian_link_id IS NOT NULL AND delivery_authorization_id IS NULL) OR (recipient_type = 'tercero_autorizado' AND receiver_guardian_id IS NULL AND receiver_guardian_link_id IS NULL AND delivery_authorization_id IS NOT NULL))");
        foreach (['deliveries', 'delivery_receipts'] as $table) {
            DB::statement("ALTER TABLE $table DROP CONSTRAINT {$table}_recipient_type_check");
            DB::statement("ALTER TABLE $table ADD CONSTRAINT {$table}_recipient_type_check CHECK (recipient_type IN ('apoderado', 'tercero_autorizado'))");
        }
        Schema::table('deliveries', function (Blueprint $table): void {
            $table->dropForeign(['representative_organization_id']);
            $table->dropIndex(['representative_organization_id']);
            $table->dropColumn([
                'subsidiary_justification', 'representative_name', 'representative_rut_ciphertext', 'representative_rut_hmac',
                'representative_organization_id', 'representative_signed_at', 'id_scan_format', 'id_scan_sha256', 'id_scanned_at',
            ]);
        });
    }
};
