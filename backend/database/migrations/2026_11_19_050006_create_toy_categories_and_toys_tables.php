<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('toy_categories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('toy_categories')->restrictOnDelete();
            $table->string('name', 120);
            $table->string('description', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->unique(['parent_id', 'name']);
            $table->index('parent_id');
        });

        DB::statement('CREATE UNIQUE INDEX toy_categories_root_name_unique ON toy_categories (name) WHERE parent_id IS NULL');

        Schema::create('toys', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('toy_category_id')->constrained()->restrictOnDelete();
            $table->string('sku', 64)->unique();
            $table->string('name', 180);
            $table->string('description', 1000)->nullable();
            $table->unsignedTinyInteger('recommended_age_min')->nullable();
            $table->unsignedTinyInteger('recommended_age_max')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->index(['toy_category_id', 'is_active']);
            $table->index(['recommended_age_min', 'recommended_age_max']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('toys');
        Schema::dropIfExists('toy_categories');
    }
};
