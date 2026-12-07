<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->softDeletesTz();
        });

        Schema::table('user_activation_approvals', function (Blueprint $table): void {
            $table->string('reference', 100)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('user_activation_approvals', function (Blueprint $table): void {
            $table->string('reference', 100)->change();
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropSoftDeletes();
        });
    }
};
