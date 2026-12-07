<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('toys', function (Blueprint $table): void {
            $table->enum('recommended_sex', ['unisex', 'F', 'M'])->default('unisex');
            $table->decimal('unit_cost', 12, 2)->nullable();
            $table->string('photo_path')->nullable();
        });
        Schema::table('inventory_balances', function (Blueprint $table): void {
            $table->integer('minimum_quantity')->default(0);
        });
        DB::statement('ALTER TABLE toys ADD CONSTRAINT toys_unit_cost_check CHECK (unit_cost >= 0)');
        DB::statement('ALTER TABLE inventory_balances ADD CONSTRAINT inventory_minimum_check CHECK (minimum_quantity >= 0)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE inventory_balances DROP CONSTRAINT inventory_minimum_check');
        DB::statement('ALTER TABLE toys DROP CONSTRAINT toys_unit_cost_check');
        Schema::table('inventory_balances', fn (Blueprint $table) => $table->dropColumn('minimum_quantity'));
        Schema::table('toys', fn (Blueprint $table) => $table->dropColumn(['recommended_sex', 'unit_cost', 'photo_path']));
    }
};
