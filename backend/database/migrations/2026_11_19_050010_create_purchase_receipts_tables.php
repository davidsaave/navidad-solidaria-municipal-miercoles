<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_receipts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('purchase_id')->constrained()->restrictOnDelete();
            $table->foreignId('delivery_point_id')->constrained()->restrictOnDelete();
            $table->foreignId('received_by')->constrained('users')->restrictOnDelete();
            $table->string('document_reference', 100)->nullable();
            $table->timestampTz('received_at');
            $table->timestampsTz();
            $table->unique(['id', 'purchase_id']);
            $table->index(['purchase_id', 'received_at']);
            $table->index('delivery_point_id');
            $table->index('received_by');
        });

        Schema::create('purchase_receipt_items', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('purchase_receipt_id');
            $table->unsignedBigInteger('purchase_item_id');
            $table->unsignedBigInteger('purchase_id');
            $table->unsignedInteger('quantity');
            $table->timestampTz('posted_at')->nullable();
            $table->timestampsTz();
            $table->foreign(['purchase_receipt_id', 'purchase_id'], 'purchase_receipt_items_receipt_purchase_fk')
                ->references(['id', 'purchase_id'])->on('purchase_receipts')->restrictOnDelete();
            $table->foreign(['purchase_item_id', 'purchase_id'], 'purchase_receipt_items_item_purchase_fk')
                ->references(['id', 'purchase_id'])->on('purchase_items')->restrictOnDelete();
            $table->unique(['purchase_receipt_id', 'purchase_item_id']);
            $table->index(['purchase_item_id', 'posted_at']);
            $table->index(['purchase_receipt_id', 'purchase_id']);
            $table->index(['purchase_item_id', 'purchase_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_receipt_items');
        Schema::dropIfExists('purchase_receipts');
    }
};
