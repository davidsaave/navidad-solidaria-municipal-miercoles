<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('deliveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('campaign_registration_id')->constrained()->restrictOnDelete();
            $table->foreignId('child_id');
            $table->enum('status', ['entregada', 'anulada'])->default('entregada');
            $table->enum('recipient_type', ['apoderado', 'tercero_autorizado']);
            $table->foreignId('receiver_guardian_id')->nullable()->constrained('guardians')->restrictOnDelete();
            $table->foreignId('receiver_guardian_link_id')->nullable();
            $table->foreignId('delivery_authorization_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->string('recipient_name_snapshot', 200);
            $table->foreignId('delivered_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('delivered_at');
            $table->foreignId('voided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('void_approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('voided_at')->nullable();
            $table->string('void_reason', 1000)->nullable();
            $table->timestampsTz();
            $table->unique(['id', 'campaign_registration_id']);
            $table->foreign(['campaign_registration_id', 'child_id'], 'deliveries_registration_child_fk')
                ->references(['id', 'child_id'])->on('campaign_registrations')->restrictOnDelete();
            $table->foreign(['receiver_guardian_link_id', 'child_id', 'receiver_guardian_id'], 'deliveries_guardian_link_fk')
                ->references(['id', 'child_id', 'guardian_id'])->on('child_guardians')->restrictOnDelete();
            $table->foreign(['delivery_authorization_id', 'campaign_registration_id'], 'deliveries_authorization_registration_fk')
                ->references(['id', 'campaign_registration_id'])->on('delivery_authorizations')->restrictOnDelete();
            $table->index(['campaign_registration_id', 'status']);
            $table->index(['receiver_guardian_id', 'delivered_at']);
            $table->index(['delivered_by', 'delivered_at']);
            $table->index('voided_by');
            $table->index('void_approved_by');
        });

        DB::statement("CREATE UNIQUE INDEX deliveries_one_current_per_registration_unique ON deliveries (campaign_registration_id) WHERE status = 'entregada'");

        Schema::create('delivery_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('delivery_id');
            $table->foreignId('campaign_registration_id');
            $table->foreignId('toy_assignment_id');
            $table->unsignedInteger('quantity');
            $table->string('toy_name_snapshot', 180);
            $table->string('toy_sku_snapshot', 64);
            $table->timestampsTz();
            $table->unique(['delivery_id', 'toy_assignment_id']);
            $table->foreign(['delivery_id', 'campaign_registration_id'], 'delivery_items_delivery_registration_fk')
                ->references(['id', 'campaign_registration_id'])->on('deliveries')->restrictOnDelete();
            $table->foreign(['toy_assignment_id', 'campaign_registration_id'], 'delivery_items_assignment_registration_fk')
                ->references(['id', 'campaign_registration_id'])->on('toy_assignments')->restrictOnDelete();
            $table->index(['delivery_id', 'campaign_registration_id']);
            $table->index('toy_assignment_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE deliveries ADD CONSTRAINT deliveries_recipient_fields_check CHECK ((recipient_type = 'apoderado' AND receiver_guardian_id IS NOT NULL AND receiver_guardian_link_id IS NOT NULL AND delivery_authorization_id IS NULL) OR (recipient_type = 'tercero_autorizado' AND receiver_guardian_id IS NULL AND receiver_guardian_link_id IS NULL AND delivery_authorization_id IS NOT NULL))");
            DB::statement("ALTER TABLE deliveries ADD CONSTRAINT deliveries_void_fields_check CHECK ((status = 'entregada' AND voided_at IS NULL AND voided_by IS NULL AND void_approved_by IS NULL AND void_reason IS NULL) OR (status = 'anulada' AND voided_at IS NOT NULL AND voided_by IS NOT NULL AND void_approved_by IS NOT NULL AND void_reason IS NOT NULL AND length(btrim(void_reason)) > 0 AND voided_by <> void_approved_by))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_items');
        Schema::dropIfExists('deliveries');
    }
};
