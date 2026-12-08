<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * CR-07: un adulto responsable sin RUN (por ejemplo, extranjero sin regularizar) puede inscribir al niño.
 * Esa inscripción solo se entrega mediante retiro subsidiario con firma del representante de la JJVV.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('guardians', function (Blueprint $table): void {
            $table->boolean('without_run')->default(false);
        });
        DB::statement('ALTER TABLE guardians ALTER COLUMN rut_ciphertext DROP NOT NULL');
        DB::statement('ALTER TABLE guardians ALTER COLUMN rut_hmac DROP NOT NULL');
        // Sin RUN no hay documento cifrado; con RUN, ambos campos son obligatorios.
        DB::statement('ALTER TABLE guardians ADD CONSTRAINT guardians_run_presence_check CHECK (without_run = (rut_hmac IS NULL) AND (rut_hmac IS NULL) = (rut_ciphertext IS NULL))');
    }

    public function down(): void
    {
        if (DB::table('guardians')->where('without_run', true)->exists()) {
            throw new RuntimeException('Hay adultos responsables registrados sin RUN; no se puede revertir sin perder información.');
        }
        DB::statement('ALTER TABLE guardians DROP CONSTRAINT guardians_run_presence_check');
        DB::statement('ALTER TABLE guardians ALTER COLUMN rut_hmac SET NOT NULL');
        DB::statement('ALTER TABLE guardians ALTER COLUMN rut_ciphertext SET NOT NULL');
        Schema::table('guardians', function (Blueprint $table): void {
            $table->dropColumn('without_run');
        });
    }
};
