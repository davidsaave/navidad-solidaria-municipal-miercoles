<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE delivery_receipts
                ALTER COLUMN signature_storage_key DROP NOT NULL,
                ALTER COLUMN signature_mime_type DROP NOT NULL,
                ALTER COLUMN signature_sha256 DROP NOT NULL,
                ADD CONSTRAINT delivery_receipts_signature_bundle_check CHECK (
                    num_nonnulls(signature_storage_key, signature_mime_type, signature_sha256) IN (0, 3)
                )
            SQL);
    }

    public function down(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE delivery_receipts
                ALTER COLUMN signature_storage_key SET NOT NULL,
                ALTER COLUMN signature_mime_type SET NOT NULL,
                ALTER COLUMN signature_sha256 SET NOT NULL,
                DROP CONSTRAINT delivery_receipts_signature_bundle_check
            SQL);
    }
};
