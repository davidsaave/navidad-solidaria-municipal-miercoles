<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('is_active')->default(false)->index();
            $table->boolean('activation_review_required')->default(true);
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('activation_review_required')->default(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['is_active', 'activation_review_required']);
        });
    }
};
