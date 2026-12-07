<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sectors', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 120)->unique();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
        });

        Schema::create('delivery_points', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('sector_id')->constrained()->restrictOnDelete();
            $table->string('code', 40)->unique();
            $table->string('name', 160);
            $table->string('address', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->unique(['sector_id', 'name']);
            $table->unique(['id', 'sector_id']);
            $table->index(['sector_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_points');
        Schema::dropIfExists('sectors');
    }
};
