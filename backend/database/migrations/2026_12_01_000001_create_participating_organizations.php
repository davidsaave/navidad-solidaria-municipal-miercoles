<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organizations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('sector_id')->constrained()->restrictOnDelete();
            $table->string('name', 160);
            $table->string('type', 32);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['sector_id', 'is_active']);
        });
        DB::statement("ALTER TABLE organizations ADD CONSTRAINT organizations_type_check CHECK (type IN ('junta_vecinos', 'jardin_infantil', 'otra'))");
        DB::statement('CREATE UNIQUE INDEX organizations_identity_unique ON organizations (sector_id, type, lower(name))');

        Schema::create('organization_memberships', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('granted_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('granted_at');
            $table->foreignId('revoked_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('revoked_at')->nullable();
            $table->index(['user_id', 'organization_id']);
            $table->index('organization_id');
        });
        DB::statement('CREATE UNIQUE INDEX organization_memberships_current_unique ON organization_memberships (user_id, organization_id) WHERE revoked_at IS NULL');
        DB::statement('ALTER TABLE organization_memberships ADD CONSTRAINT organization_memberships_revocation_check CHECK ((revoked_at IS NULL) = (revoked_by IS NULL) AND (revoked_at IS NULL OR revoked_at >= granted_at))');

        Schema::table('campaign_registrations', function (Blueprint $table): void {
            $table->foreignId('organization_id')->nullable()->constrained()->restrictOnDelete();
            $table->index(['organization_id', 'campaign_id']);
        });
    }

    public function down(): void
    {
        Schema::table('campaign_registrations', function (Blueprint $table): void {
            $table->dropIndex(['organization_id', 'campaign_id']);
            $table->dropConstrainedForeignId('organization_id');
        });
        Schema::dropIfExists('organization_memberships');
        Schema::dropIfExists('organizations');
    }
};
