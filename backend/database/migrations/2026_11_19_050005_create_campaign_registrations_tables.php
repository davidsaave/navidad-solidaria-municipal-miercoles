<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campaign_code_counters', function (Blueprint $table): void {
            $table->foreignId('campaign_id')->primary()->constrained()->cascadeOnDelete();
            $table->unsignedInteger('last_number')->default(0);
            $table->timestampsTz();
        });

        Schema::create('campaign_registrations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('campaign_id')->constrained()->restrictOnDelete();
            $table->foreignId('child_id')->constrained()->restrictOnDelete();
            $table->foreignId('delivery_point_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('sequence_number');
            $table->string('code', 32)->unique();
            $table->enum('status', ['registrado', 'juguete_asignado', 'entregado', 'anulado'])->default('registrado');
            $table->timestampTz('registered_at')->useCurrent();
            $table->timestampTz('cancelled_at')->nullable();
            $table->string('cancellation_reason', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
            $table->unique(['campaign_id', 'child_id']);
            $table->unique(['campaign_id', 'sequence_number']);
            $table->unique(['id', 'delivery_point_id']);
            $table->unique(['id', 'child_id']);
            $table->index(['child_id', 'status']);
            $table->index(['campaign_id', 'status']);
            $table->index(['delivery_point_id', 'status']);
            $table->index('created_by');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campaign_registrations');
        Schema::dropIfExists('campaign_code_counters');
    }
};
