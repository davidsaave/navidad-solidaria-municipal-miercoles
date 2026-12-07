<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('guardians', function (Blueprint $table): void {
            $table->id();
            $table->string('first_name', 100);
            $table->string('last_name', 100);
            $table->string('second_last_name', 100)->nullable();
            $table->text('rut_ciphertext');
            $table->char('rut_hmac', 64)->unique();
            $table->text('phone_ciphertext')->nullable();
            $table->text('email_ciphertext')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->index(['last_name', 'first_name']);
        });

        Schema::create('children', function (Blueprint $table): void {
            $table->id();
            $table->string('first_name', 100);
            $table->string('last_name', 100);
            $table->string('second_last_name', 100)->nullable();
            $table->date('birth_date');
            $table->text('rut_ciphertext')->nullable();
            $table->char('rut_hmac', 64)->nullable();
            $table->enum('status', ['active', 'archived'])->default('active');
            $table->enum('duplicate_review_status', ['no_aplica', 'pendiente', 'no_duplicado', 'duplicado_confirmado'])->default('no_aplica');
            $table->foreignId('duplicate_reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('possible_duplicate_of')->nullable()->constrained('children')->restrictOnDelete();
            $table->timestampTz('duplicate_reviewed_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
            $table->unique(['id', 'birth_date']);
            $table->index(['last_name', 'first_name', 'birth_date']);
            $table->index(['birth_date', 'status']);
            $table->index(['duplicate_review_status', 'created_at']);
            $table->index('duplicate_reviewed_by');
            $table->index('possible_duplicate_of');
            $table->index('created_by');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('CREATE UNIQUE INDEX children_rut_hmac_unique ON children (rut_hmac) WHERE rut_hmac IS NOT NULL');
        } else {
            Schema::table('children', function (Blueprint $table): void {
                $table->unique('rut_hmac', 'children_rut_hmac_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('children');
        Schema::dropIfExists('guardians');
    }
};
