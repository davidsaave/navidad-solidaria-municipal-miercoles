<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_receipts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('delivery_id')->unique()->constrained()->restrictOnDelete();
            $table->uuid('receipt_uuid')->unique();
            $table->string('registration_code_snapshot', 32);
            $table->string('child_name_snapshot', 305);
            $table->string('recipient_name_snapshot', 200);
            $table->enum('recipient_type', ['apoderado', 'tercero_autorizado']);
            $table->string('staff_name_snapshot', 200);
            $table->timestampTz('delivered_at');
            $table->jsonb('items_snapshot');
            $table->text('signature_storage_key');
            $table->string('signature_mime_type', 100);
            $table->char('signature_sha256', 64);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('created_at')->useCurrent();
            $table->index('delivered_at');
            $table->index('created_by');
        });

        Schema::create('delivery_evidence', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('delivery_id')->constrained()->restrictOnDelete();
            $table->string('storage_key', 500)->unique();
            $table->char('sha256', 64);
            $table->string('mime_type', 100);
            $table->unsignedInteger('size_bytes');
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('created_at')->useCurrent();
            $table->index(['delivery_id', 'created_at']);
            $table->index('uploaded_by');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE delivery_receipts ADD CONSTRAINT delivery_receipts_snapshot_check CHECK (jsonb_typeof(items_snapshot) = 'array' AND jsonb_array_length(items_snapshot) > 0)");
            DB::statement("ALTER TABLE delivery_receipts ADD CONSTRAINT delivery_receipts_sha256_check CHECK (signature_sha256 ~ '^[0-9a-f]{64}$')");
            DB::statement("ALTER TABLE delivery_receipts ADD CONSTRAINT delivery_receipts_signature_mime_check CHECK (signature_mime_type IN ('image/png', 'image/jpeg'))");
            DB::statement("ALTER TABLE delivery_evidence ADD CONSTRAINT delivery_evidence_sha256_check CHECK (sha256 ~ '^[0-9a-f]{64}$')");
            DB::statement("ALTER TABLE delivery_evidence ADD CONSTRAINT delivery_evidence_image_mime_check CHECK (mime_type IN ('image/jpeg', 'image/png', 'image/webp'))");
            DB::statement('ALTER TABLE delivery_evidence ADD CONSTRAINT delivery_evidence_size_check CHECK (size_bytes > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_evidence');
        Schema::dropIfExists('delivery_receipts');
    }
};
