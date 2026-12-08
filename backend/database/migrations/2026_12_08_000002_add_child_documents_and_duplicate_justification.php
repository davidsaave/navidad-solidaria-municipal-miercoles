<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // CR-04: el documento del niño puede ser RUT o IPE. Se reutilizan las columnas cifradas
        // existentes; el HMAC lleva un prefijo distinto por tipo, así que no hay colisiones.
        Schema::table('children', function (Blueprint $table): void {
            $table->string('document_type', 3)->nullable();
        });
        DB::statement("UPDATE children SET document_type = 'rut' WHERE rut_hmac IS NOT NULL");
        DB::statement("ALTER TABLE children ADD CONSTRAINT children_document_type_check CHECK (document_type IN ('rut', 'ipe'))");
        DB::statement('ALTER TABLE children ADD CONSTRAINT children_document_pair_check CHECK ((document_type IS NULL) = (rut_hmac IS NULL))');

        // CR-05: una inscripción duplicada justificada crea un segundo registro con el mismo documento,
        // que la municipalidad vincula o descarta. El índice deja de ser único.
        DB::statement('DROP INDEX IF EXISTS children_rut_hmac_unique');
        DB::statement('CREATE INDEX children_document_hmac_index ON children (rut_hmac) WHERE rut_hmac IS NOT NULL');

        Schema::table('campaign_registrations', function (Blueprint $table): void {
            $table->text('duplicate_justification')->nullable();
        });
        DB::statement('ALTER TABLE campaign_registrations ADD CONSTRAINT registration_duplicate_justification_check CHECK (duplicate_justification IS NULL OR length(btrim(duplicate_justification)) >= 15)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE campaign_registrations DROP CONSTRAINT registration_duplicate_justification_check');
        Schema::table('campaign_registrations', function (Blueprint $table): void {
            $table->dropColumn('duplicate_justification');
        });
        DB::statement('DROP INDEX IF EXISTS children_document_hmac_index');
        DB::statement('CREATE UNIQUE INDEX children_rut_hmac_unique ON children (rut_hmac) WHERE rut_hmac IS NOT NULL');
        DB::statement('ALTER TABLE children DROP CONSTRAINT children_document_pair_check');
        DB::statement('ALTER TABLE children DROP CONSTRAINT children_document_type_check');
        Schema::table('children', function (Blueprint $table): void {
            $table->dropColumn('document_type');
        });
    }
};
