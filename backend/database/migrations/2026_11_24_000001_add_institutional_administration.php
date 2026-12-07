<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('administration_installation', function (Blueprint $table): void {
            $table->boolean('singleton')->primary();
            $table->uuid('installation_id')->unique();
            $table->string('environment', 32);
            $table->string('state', 16);
        });
        DB::statement("ALTER TABLE administration_installation ADD CONSTRAINT administration_installation_state_check CHECK (singleton AND state IN ('initial', 'established'))");

        Schema::create('institutional_admin_authorizations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('operation', 16);
            $table->string('key_id', 64);
            $table->string('identity_reference', 100);
            $table->string('reason', 32);
            $table->char('payload_sha256', 64);
            $table->timestampTz('issued_at');
            $table->timestampTz('authorization_expires_at');
            $table->timestampTz('consumed_at');
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->unsignedBigInteger('session_generation')->default(0);
        });

        Schema::table('user_activation_approvals', function (Blueprint $table): void {
            $table->unsignedBigInteger('approved_by')->nullable()->change();
            $table->foreignUuid('institutional_authorization_id')->nullable()->unique()
                ->constrained('institutional_admin_authorizations')->restrictOnDelete();
        });
        DB::statement('ALTER TABLE user_activation_approvals ADD CONSTRAINT user_activation_approval_approver_check CHECK ((approved_by IS NULL) <> (institutional_authorization_id IS NULL))');
    }

    public function down(): void
    {
        if (DB::table('institutional_admin_authorizations')->exists() || DB::table('administration_installation')->exists()) {
            throw new RuntimeException('La reversión requiere un plan que conserve el aprovisionamiento, las decisiones y el historial institucional.');
        }

        DB::statement('ALTER TABLE user_activation_approvals DROP CONSTRAINT user_activation_approval_approver_check');
        Schema::table('user_activation_approvals', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('institutional_authorization_id');
            $table->unsignedBigInteger('approved_by')->nullable(false)->change();
        });
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('session_generation');
        });
        Schema::drop('institutional_admin_authorizations');
        Schema::drop('administration_installation');
    }
};
