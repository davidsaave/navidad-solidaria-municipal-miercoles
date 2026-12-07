<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_balances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('toy_id')->constrained()->restrictOnDelete();
            $table->foreignId('delivery_point_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('on_hand_quantity')->default(0);
            $table->unsignedBigInteger('reserved_quantity')->default(0);
            $table->timestampsTz();
            $table->unique(['toy_id', 'delivery_point_id']);
            $table->unique(['id', 'delivery_point_id']);
            $table->index(['delivery_point_id', 'toy_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_balances');
    }
};
