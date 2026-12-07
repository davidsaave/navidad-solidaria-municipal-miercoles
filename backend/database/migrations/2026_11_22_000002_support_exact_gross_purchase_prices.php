<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_items', function (Blueprint $table): void {
            $table->enum('price_basis', ['net', 'gross'])->default('net');
        });
        DB::statement('ALTER TABLE purchase_items DROP CONSTRAINT purchase_item_vat_check');
        DB::statement(<<<'SQL'
            ALTER TABLE purchase_items ADD CONSTRAINT purchase_item_vat_check CHECK (
                (price_basis = 'net' AND unit_vat_clp = round(unit_net_price_clp::numeric * vat_rate_basis_points / 10000))
                OR
                (price_basis = 'gross' AND unit_net_price_clp = round(unit_total_clp::numeric * 10000 / (10000 + vat_rate_basis_points)))
            )
            SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE purchase_items DROP CONSTRAINT purchase_item_vat_check');
        // PostgreSQL rejects the rollback if any recorded price would violate the previous rule.
        DB::statement('ALTER TABLE purchase_items ADD CONSTRAINT purchase_item_vat_check CHECK (unit_vat_clp = round(unit_net_price_clp::numeric * vat_rate_basis_points / 10000))');
        Schema::table('purchase_items', fn (Blueprint $table) => $table->dropColumn('price_basis'));
    }
};
