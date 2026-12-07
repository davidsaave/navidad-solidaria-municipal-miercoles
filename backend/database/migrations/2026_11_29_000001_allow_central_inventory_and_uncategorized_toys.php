<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE toys ALTER COLUMN toy_category_id DROP NOT NULL');
        DB::statement('ALTER TABLE inventory_balances ALTER COLUMN delivery_point_id DROP NOT NULL');
        DB::statement('CREATE UNIQUE INDEX inventory_balances_central_toy_unique ON inventory_balances (toy_id) WHERE delivery_point_id IS NULL');
        DB::statement('ALTER TABLE inventory_balances ADD CONSTRAINT inventory_balances_central_unreserved CHECK (delivery_point_id IS NOT NULL OR reserved_quantity = 0)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE toys ALTER COLUMN toy_category_id SET NOT NULL');
        DB::statement('ALTER TABLE inventory_balances ALTER COLUMN delivery_point_id SET NOT NULL');
        DB::statement('ALTER TABLE inventory_balances DROP CONSTRAINT inventory_balances_central_unreserved');
        DB::statement('DROP INDEX inventory_balances_central_toy_unique');
    }
};
