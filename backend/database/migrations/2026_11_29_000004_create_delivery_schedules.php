<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_schedules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('campaign_id')->constrained()->restrictOnDelete();
            $table->foreignId('delivery_point_id')->constrained()->restrictOnDelete();
            $table->date('delivery_date');
            $table->time('starts_at');
            $table->time('ends_at');
            $table->timestampsTz();
            $table->unique(['campaign_id', 'delivery_point_id']);
            $table->index('delivery_point_id');
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE delivery_schedules ADD CONSTRAINT delivery_schedules_ordered_hours CHECK (ends_at > starts_at)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_schedules');
    }
};
