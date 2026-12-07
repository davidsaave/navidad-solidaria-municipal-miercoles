<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('purchase_id')->constrained()->restrictOnDelete();
            $table->foreignId('toy_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('ordered_quantity');
            $table->unsignedInteger('received_quantity')->default(0);
            $table->unsignedBigInteger('unit_net_price_clp');
            $table->unsignedSmallInteger('vat_rate_basis_points')->default(1900);
            $table->unsignedBigInteger('unit_vat_clp');
            $table->unsignedBigInteger('unit_total_clp');
            $table->timestampsTz();
            $table->unique(['purchase_id', 'toy_id']);
            $table->unique(['id', 'purchase_id']);
            $table->index(['toy_id', 'purchase_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_items');
    }
};
