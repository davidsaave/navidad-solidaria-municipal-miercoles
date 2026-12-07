<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('campaigns', function (Blueprint $table): void {
            $table->text('description')->nullable()->after('name');
        });

        Schema::table('children', function (Blueprint $table): void {
            $table->string('sex', 20)->nullable()->after('birth_date');
            $table->string('address', 255)->nullable()->after('sex');
            $table->foreignId('sector_id')->nullable()->after('address')->constrained()->restrictOnDelete();
            $table->text('observations')->nullable()->after('sector_id');
            $table->index('sector_id');
        });
    }

    public function down(): void
    {
        Schema::table('children', function (Blueprint $table): void {
            $table->dropIndex(['sector_id']);
            $table->dropConstrainedForeignId('sector_id');
            $table->dropColumn(['sex', 'address', 'observations']);
        });

        Schema::table('campaigns', function (Blueprint $table): void {
            $table->dropColumn('description');
        });
    }
};
