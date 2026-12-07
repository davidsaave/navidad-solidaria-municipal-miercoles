<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('toy_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('campaign_registration_id');
            $table->foreignId('delivery_point_id');
            $table->foreignId('inventory_balance_id');
            $table->unsignedInteger('quantity');
            $table->enum('status', ['reservado', 'entregado', 'cancelado'])->default('reservado');
            $table->foreignId('assigned_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('reserved_at')->useCurrent();
            $table->timestampTz('cancelled_at')->nullable();
            $table->string('cancellation_reason', 500)->nullable();
            $table->timestampTz('delivered_at')->nullable();
            $table->timestampsTz();
            $table->foreign(['campaign_registration_id', 'delivery_point_id'], 'toy_assignments_registration_point_fk')
                ->references(['id', 'delivery_point_id'])->on('campaign_registrations')->restrictOnDelete();
            $table->foreign(['inventory_balance_id', 'delivery_point_id'], 'toy_assignments_balance_point_fk')
                ->references(['id', 'delivery_point_id'])->on('inventory_balances')->restrictOnDelete();
            $table->unique(['id', 'campaign_registration_id']);
            $table->index('delivery_point_id');
            $table->index(['campaign_registration_id', 'status']);
            $table->index(['inventory_balance_id', 'status']);
            $table->index('assigned_by');
            $table->index('cancelled_by');
        });

        DB::statement("CREATE UNIQUE INDEX toy_assignments_one_active_toy_unique ON toy_assignments (campaign_registration_id, inventory_balance_id) WHERE status IN ('reservado', 'entregado')");
    }

    public function down(): void
    {
        Schema::dropIfExists('toy_assignments');
    }
};
