<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $table): void {
            $table->id();
            $table->string('legal_name', 180);
            $table->text('rut_ciphertext')->nullable();
            $table->char('rut_hmac', 64)->nullable()->unique();
            $table->text('contact_email_ciphertext')->nullable();
            $table->text('contact_phone_ciphertext')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->index(['legal_name', 'is_active']);
        });

        Schema::create('purchases', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('campaign_id')->constrained()->restrictOnDelete();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('document_reference', 100)->nullable();
            $table->date('ordered_on')->nullable();
            $table->enum('status', ['borrador', 'ordenada', 'recepcion_parcial', 'recibida', 'anulada'])->default('borrador');
            $table->text('notes')->nullable();
            $table->timestampsTz();
            $table->index(['campaign_id', 'status']);
            $table->index(['supplier_id', 'ordered_on']);
            $table->index('created_by');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchases');
        Schema::dropIfExists('suppliers');
    }
};
