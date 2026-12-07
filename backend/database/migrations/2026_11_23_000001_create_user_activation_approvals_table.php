<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // An installation that ran the previous version has no trusted account classification.
        if (! Schema::hasColumn('users', 'activation_review_required')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->boolean('activation_review_required')->default(true);
            });

            Schema::table('users', function (Blueprint $table): void {
                $table->boolean('activation_review_required')->default(false)->change();
                $table->boolean('is_active')->default(false)->change();
            });

            DB::table('users')->where('is_active', true)->update(['is_active' => false]);
        }

        Schema::create('user_activation_approvals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('approved_by')->constrained('users')->restrictOnDelete()->index();
            $table->char('identity_fingerprint', 64);
            $table->string('reference', 100);
            $table->timestampTz('expires_at');
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampsTz();
            $table->index(['user_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_activation_approvals');
    }
};
