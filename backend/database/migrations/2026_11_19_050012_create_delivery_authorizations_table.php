<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_authorizations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('campaign_registration_id')->constrained()->restrictOnDelete();
            $table->foreignId('authorizing_guardian_id')->constrained('guardians')->restrictOnDelete();
            $table->enum('method', ['codigo_unico', 'presencial']);
            $table->string('authorized_person_name', 200);
            $table->char('code_hmac', 64)->nullable();
            $table->unique('code_hmac');
            $table->text('authorized_person_rut_ciphertext');
            $table->char('authorized_person_rut_hmac', 64);
            $table->unsignedTinyInteger('failed_attempts')->default(0);
            $table->timestampTz('expires_at')->nullable();
            $table->timestampTz('locked_at')->nullable();
            $table->timestampTz('consumed_at')->nullable();
            $table->foreignId('documented_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('documented_at')->nullable();
            $table->string('documentation_reference', 500)->nullable();
            $table->foreignId('issued_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampsTz();
            $table->unique(['id', 'campaign_registration_id']);
            $table->index(['campaign_registration_id', 'revoked_at', 'consumed_at']);
            $table->index('authorizing_guardian_id');
            $table->index('issued_by');
            $table->index('documented_by');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE delivery_authorizations ADD CONSTRAINT delivery_authorizations_method_fields_check CHECK (length(btrim(authorized_person_name)) > 0 AND ((method = 'codigo_unico' AND expires_at IS NOT NULL AND documented_by IS NULL AND documented_at IS NULL AND ((revoked_at IS NULL AND consumed_at IS NULL AND locked_at IS NULL AND code_hmac IS NOT NULL) OR ((revoked_at IS NOT NULL OR consumed_at IS NOT NULL OR locked_at IS NOT NULL) AND code_hmac IS NULL))) OR (method = 'presencial' AND code_hmac IS NULL AND expires_at IS NULL AND documented_by IS NOT NULL AND documented_at IS NOT NULL AND documentation_reference IS NOT NULL AND length(btrim(documentation_reference)) > 0)) AND (code_hmac IS NULL OR code_hmac ~ '^[0-9a-f]{64}$'))");
            DB::statement("ALTER TABLE delivery_authorizations ADD CONSTRAINT delivery_authorizations_person_rut_check CHECK (authorized_person_rut_ciphertext IS NOT NULL AND authorized_person_rut_hmac ~ '^[0-9a-f]{64}$')");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_authorizations');
    }
};
