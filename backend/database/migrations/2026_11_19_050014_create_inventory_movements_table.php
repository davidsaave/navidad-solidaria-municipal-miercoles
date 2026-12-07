<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_movements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('inventory_balance_id')->constrained()->restrictOnDelete();
            $table->enum('movement_type', ['recepcion', 'reserva', 'liberacion_reserva', 'entrega', 'reversion_entrega', 'ajuste']);
            $table->bigInteger('on_hand_delta');
            $table->bigInteger('reserved_delta');
            $table->unsignedBigInteger('on_hand_after');
            $table->unsignedBigInteger('reserved_after');
            $table->foreignId('purchase_receipt_item_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->foreignId('toy_assignment_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('delivery_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('reversal_of_movement_id')->nullable()->unique()->constrained('inventory_movements')->restrictOnDelete();
            $table->uuid('idempotency_key')->unique();
            $table->string('reason', 1000)->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('occurred_at')->useCurrent();
            $table->unique(['id', 'inventory_balance_id', 'toy_assignment_id', 'delivery_id'], 'inventory_movements_reversal_source_unique');
            $table->foreign(['reversal_of_movement_id', 'inventory_balance_id', 'toy_assignment_id', 'delivery_id'], 'inventory_movements_reversal_source_fk')
                ->references(['id', 'inventory_balance_id', 'toy_assignment_id', 'delivery_id'])->on('inventory_movements')->restrictOnDelete();
            $table->index(['inventory_balance_id', 'occurred_at']);
            $table->index(['toy_assignment_id', 'movement_type']);
            $table->index(['delivery_id', 'movement_type']);
            $table->index('created_by');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE inventory_movements ADD CONSTRAINT inventory_movements_delta_check CHECK (on_hand_delta <> 0 OR reserved_delta <> 0)');
            DB::statement('ALTER TABLE inventory_movements ADD CONSTRAINT inventory_movements_after_check CHECK (reserved_after <= on_hand_after)');
            DB::statement("ALTER TABLE inventory_movements ADD CONSTRAINT inventory_movements_reason_check CHECK (movement_type NOT IN ('ajuste', 'reversion_entrega') OR (reason IS NOT NULL AND length(btrim(reason)) > 0))");
            DB::statement("ALTER TABLE inventory_movements ADD CONSTRAINT inventory_movements_source_check CHECK ((movement_type = 'recepcion' AND purchase_receipt_item_id IS NOT NULL AND toy_assignment_id IS NULL AND delivery_id IS NULL AND reversal_of_movement_id IS NULL) OR (movement_type IN ('reserva', 'liberacion_reserva') AND toy_assignment_id IS NOT NULL AND purchase_receipt_item_id IS NULL AND delivery_id IS NULL AND reversal_of_movement_id IS NULL) OR (movement_type = 'entrega' AND toy_assignment_id IS NOT NULL AND delivery_id IS NOT NULL AND purchase_receipt_item_id IS NULL AND reversal_of_movement_id IS NULL) OR (movement_type = 'reversion_entrega' AND reversal_of_movement_id IS NOT NULL AND toy_assignment_id IS NOT NULL AND delivery_id IS NOT NULL AND purchase_receipt_item_id IS NULL) OR (movement_type = 'ajuste' AND purchase_receipt_item_id IS NULL AND toy_assignment_id IS NULL AND delivery_id IS NULL AND reversal_of_movement_id IS NULL))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_movements');
    }
};
