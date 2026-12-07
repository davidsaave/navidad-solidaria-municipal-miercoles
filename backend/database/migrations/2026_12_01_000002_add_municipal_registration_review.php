<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('children', function (Blueprint $table): void {
            $table->foreignId('municipal_canonical_id')->nullable()->constrained('children')->restrictOnDelete();
            $table->index('municipal_canonical_id');
        });

        Schema::table('campaign_registrations', function (Blueprint $table): void {
            $table->date('age_reference_on')->nullable();
            $table->string('validation_status', 25)->nullable();
            $table->index(['validation_status', 'campaign_id']);
        });
        DB::statement("ALTER TABLE campaign_registrations ADD CONSTRAINT municipal_validation_status_check CHECK (validation_status IN ('pending', 'validated', 'observed', 'duplicate'))");
        DB::statement('ALTER TABLE children ADD CONSTRAINT municipal_identity_not_self CHECK (municipal_canonical_id <> id)');

        Schema::create('municipal_registration_matches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('campaign_registration_id')->constrained()->restrictOnDelete();
            $table->index('campaign_registration_id');
            $table->foreignId('candidate_child_id')->constrained('children')->restrictOnDelete();
            $table->index('candidate_child_id');
            $table->string('resolution', 12)->nullable();
            $table->unique(['campaign_registration_id', 'candidate_child_id'], 'municipal_registration_match_unique');
        });
        DB::statement("ALTER TABLE municipal_registration_matches ADD CONSTRAINT municipal_match_resolution_check CHECK (resolution IN ('distinct', 'duplicate'))");

        Schema::create('municipal_registration_decisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('campaign_registration_id')->constrained()->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->index('actor_id');
            $table->foreignId('municipal_registration_match_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('decision', 25);
            $table->text('reason')->nullable();
            $table->timestampTz('decided_at');
        });
        DB::statement("ALTER TABLE municipal_registration_decisions ADD CONSTRAINT municipal_decision_check CHECK (decision IN ('validated', 'observed', 'distinct', 'duplicate') AND (decision = 'validated' OR nullif(btrim(reason), '') IS NOT NULL) AND ((decision IN ('distinct', 'duplicate')) = (municipal_registration_match_id IS NOT NULL)))");

        Schema::create('campaign_effective_awards', function (Blueprint $table): void {
            $table->foreignId('campaign_id')->constrained()->restrictOnDelete();
            $table->foreignId('child_id')->constrained()->restrictOnDelete();
            $table->index('child_id');
            $table->foreignId('delivery_id')->unique()->constrained()->cascadeOnDelete();
            $table->primary(['campaign_id', 'child_id']);
        });
        DB::statement(<<<'SQL'
            INSERT INTO campaign_effective_awards (campaign_id, child_id, delivery_id)
            SELECT r.campaign_id, r.child_id, d.id
            FROM deliveries d JOIN campaign_registrations r ON r.id = d.campaign_registration_id
            WHERE d.status = 'entregada'
            SQL);
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION synchronize_campaign_effective_award() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                PERFORM pg_advisory_xact_lock(20261201, 33);
                DELETE FROM campaign_effective_awards WHERE delivery_id = NEW.id;
                IF NEW.status = 'entregada' THEN
                    INSERT INTO campaign_effective_awards (campaign_id, child_id, delivery_id)
                    SELECT r.campaign_id, coalesce(c.municipal_canonical_id, c.id), NEW.id
                    FROM campaign_registrations r JOIN children c ON c.id = r.child_id
                    WHERE r.id = NEW.campaign_registration_id;
                END IF;
                RETURN NEW;
            END;
            $$;
            CREATE TRIGGER campaign_effective_award_sync AFTER INSERT OR UPDATE OF status, campaign_registration_id
                ON deliveries FOR EACH ROW EXECUTE FUNCTION synchronize_campaign_effective_award();
            SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER campaign_effective_award_sync ON deliveries; DROP FUNCTION synchronize_campaign_effective_award();');
        Schema::dropIfExists('campaign_effective_awards');
        Schema::dropIfExists('municipal_registration_decisions');
        Schema::dropIfExists('municipal_registration_matches');
        DB::statement('ALTER TABLE campaign_registrations DROP CONSTRAINT municipal_validation_status_check');
        Schema::table('campaign_registrations', function (Blueprint $table): void {
            $table->dropIndex(['validation_status', 'campaign_id']);
            $table->dropColumn(['validation_status', 'age_reference_on']);
        });
        DB::statement('ALTER TABLE children DROP CONSTRAINT municipal_identity_not_self');
        Schema::table('children', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('municipal_canonical_id');
        });
    }
};
