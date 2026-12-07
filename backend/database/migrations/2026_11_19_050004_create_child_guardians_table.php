<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('child_guardians', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('child_id')->constrained()->restrictOnDelete();
            $table->foreignId('guardian_id')->constrained()->restrictOnDelete();
            $table->string('relationship', 40);
            $table->boolean('is_primary')->default(false);
            $table->boolean('authorized_to_collect')->default(false);
            $table->timestampTz('ended_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
            $table->unique(['id', 'child_id', 'guardian_id']);
            $table->index(['guardian_id', 'ended_at']);
            $table->index('child_id');
            $table->index('created_by');
        });

        DB::statement('CREATE UNIQUE INDEX child_guardians_one_current_pair_unique ON child_guardians (child_id, guardian_id) WHERE ended_at IS NULL');
        DB::statement('CREATE UNIQUE INDEX child_guardians_one_current_primary_unique ON child_guardians (child_id) WHERE is_primary = '.(DB::getDriverName() === 'pgsql' ? 'true' : '1').' AND ended_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('child_guardians');
    }
};
