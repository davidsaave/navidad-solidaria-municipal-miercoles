<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\User;
use App\Models\UserActivationApproval;
use App\Support\RoleNames;
use Carbon\CarbonInterface;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class AdministrativeContinuityTest extends TestCase
{
    use RefreshDatabase;

    private User $reviewer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeader('Origin', 'http://localhost:5173');

        $this->travelTo(now('UTC')->setDate(2026, 11, 24)->setTime(12, 0));
        $this->seed(RolePermissionSeeder::class);
        $this->reviewer = User::factory()->create();
        $this->reviewer->assignRole(RoleNames::ADMINISTRATOR);
    }

    public function test_alerts_use_the_closest_threshold_once_and_report_simultaneous_expiry(): void
    {
        foreach ([1, 7, 15, 30] as $days) {
            $this->historical(now()->addDays($days));
        }
        $this->historical(now()->addDay()->addHour());
        $this->historical(now()->addDays(31));
        $expired = $this->historical(now());
        $this->authenticate($this->reviewer);

        $first = $this->getJson('/api/administration/continuity')->assertOk()
            ->assertJsonPath('eligible_count', 7)
            ->assertJsonPath('simultaneous.0.count', 2)
            ->assertJsonPath('approvals.6.expired', true)
            ->assertJsonPath('approvals.6.user_id', $expired->id)
            ->assertJsonPath('approvals.6.renewable', false);
        $this->assertSame([1, 7, 15, 30, 7, null, null], array_column($first->json('approvals'), 'threshold_days'));
        $this->assertSame([6, 4, 3, 2], array_column($first->json('coverage'), 'eligible_count'));
        $this->assertSame(['user_id', 'approval_id', 'expires_at', 'expired', 'threshold_days', 'renewable'], array_keys($first->json('approvals.0')));
        $this->getJson('/api/administration/continuity')->assertOk()->assertExactJson($first->json());
        $this->assertTrue($expired->fresh()->is_active);
        $this->assertDatabaseCount('activity_logs', 0);
    }

    public function test_coverage_uses_configured_thresholds_and_counts_a_single_eligible_administrator(): void
    {
        config(['administrative_continuity.alert_days' => ['3', '2', '2', 'invalid', '0']]);
        $this->reviewer = $this->historical(now()->addDays(2));
        User::query()->where('id', '<>', $this->reviewer->id)->update(['is_active' => false]);
        $this->authenticate($this->reviewer);

        $this->getJson('/api/administration/continuity')->assertOk()
            ->assertJsonPath('eligible_count', 1)
            ->assertJsonPath('approvals.0.threshold_days', 2)
            ->assertJsonPath('coverage', [
                ['days' => 2, 'eligible_count' => 0],
                ['days' => 3, 'eligible_count' => 0],
            ]);
    }

    public function test_renewal_preserves_history_and_audit_and_rejects_a_stale_version(): void
    {
        foreach (['America/Mexico_City', 'Asia/Kathmandu'] as $zone) {
            DB::statement("SET LOCAL TIME ZONE '{$zone}'");
            $target = $this->historical(now()->addDay());
            $old = $target->activationApproval;
            $expiry = now('UTC')->addDays(2);
            $payload = $this->payload($target, $expiry->copy()->setTimezone($zone));
            $this->authenticate($this->reviewer);

            $result = $this->postJson($this->renewalUrl($target), $payload)->assertCreated()
                ->assertJsonPath('issued_at', now('UTC')->toIso8601String())
                ->assertJsonPath('expires_at', $expiry->toIso8601String());
            $latest = $target->fresh()->activationApproval;
            $this->assertSame($latest->id, $result->json('approval_id'));
            $this->assertSame($this->reviewer->id, $latest->approved_by);
            $this->assertSame($old->id, $payload['approval_id']);
            $this->assertSame(now()->timestamp, $old->fresh()->revoked_at->timestamp);
            $this->assertSame($old->expires_at->timestamp, $old->fresh()->expires_at->timestamp);
            $this->assertTrue($target->fresh()->canSignIn());
            $this->assertSame(2, UserActivationApproval::query()->where('user_id', $target->id)->count());
            $audit = ActivityLog::query()->where('event', 'user.activation_renewed')->where('subject_id', $target->id)->sole();
            $this->assertSame($this->reviewer->id, $audit->actor_user_id);
            $this->assertSame([
                'approval_id' => $latest->id,
                'previous_approval_id' => $old->id,
                'reason' => 'continuity_review',
            ], $audit->metadata);
            $this->postJson($this->renewalUrl($target), $payload)->assertConflict();
            $this->assertSame(2, UserActivationApproval::query()->where('user_id', $target->id)->count());
        }
    }

    public function test_endpoints_deny_anonymous_users_and_non_administrators_with_the_permission(): void
    {
        $target = $this->historical(now()->addDay());
        $this->getJson('/api/administration/continuity')->assertUnauthorized();
        $this->postJson($this->renewalUrl($target), $this->payload($target))->assertUnauthorized();

        $coordinator = User::factory()->create();
        $coordinator->assignRole(RoleNames::COORDINATOR);
        $this->authenticate($coordinator);
        $this->getJson('/api/administration/continuity')->assertForbidden();
        $this->postJson($this->renewalUrl($target), $this->payload($target))->assertForbidden();
        $coordinator->givePermissionTo(Permission::findByName('users.deactivate', 'web'));
        $this->getJson('/api/administration/continuity')->assertForbidden();
        $this->postJson($this->renewalUrl($target), $this->payload($target))->assertForbidden();
    }

    public function test_self_renewal_disabled_accounts_and_invalid_requests_are_rejected(): void
    {
        $target = $this->historical(now()->addDay());
        $this->authenticate($target);
        $this->postJson($this->renewalUrl($target), $this->payload($target))->assertUnprocessable();

        $this->authenticate($this->reviewer);
        $payload = $this->payload($target);
        $this->postJson($this->renewalUrl($target), array_replace($payload, ['reason' => '']))
            ->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->postJson($this->renewalUrl($target), array_replace($payload, ['expires_at' => '2026-12-31T00:00:00']))
            ->assertUnprocessable()->assertJsonValidationErrors('expires_at');
        $this->postJson($this->renewalUrl($target), $this->payload($target, $target->activationApproval->expires_at))
            ->assertUnprocessable()->assertJsonValidationErrors('expires_at');

        $target->update(['is_active' => false]);
        $this->postJson($this->renewalUrl($target), $payload)->assertUnprocessable();
        $this->assertFalse($target->fresh()->is_active);
        $this->assertNull($target->fresh()->activationApproval->revoked_at);
        $this->assertDatabaseCount('user_activation_approvals', 1);
        $this->assertDatabaseCount('activity_logs', 0);
    }

    public function test_expired_administrator_cannot_renew_and_expired_target_requires_a_new_approval(): void
    {
        $actor = $this->historical(now()->addSecond());
        $target = $this->historical(now()->addSecond());
        $this->authenticate($actor);
        $this->getJson('/api/me')->assertOk()->assertJsonPath('data.id', $actor->id);
        $this->travel(1)->second();
        $this->postJson($this->renewalUrl($target), $this->payload($target))->assertUnauthorized();

        $this->authenticate($this->reviewer);
        $this->postJson($this->renewalUrl($target), $this->payload($target))->assertUnprocessable();
        $this->assertDatabaseCount('user_activation_approvals', 2);
        $this->assertDatabaseCount('activity_logs', 0);
    }

    private function authenticate(User $user): void
    {
        Auth::forgetGuards();
        $this->app['session.store']->flush();
        $this->actingAs($user, 'web');
    }

    private function historical(CarbonInterface $expiresAt): User
    {
        $user = User::factory()->create();
        $user->forceFill(['activation_review_required' => true])->save();
        $user->assignRole(RoleNames::ADMINISTRATOR);
        $user->activationApproval()->create([
            'approved_by' => $this->reviewer->id,
            'identity_fingerprint' => $user->activationIdentityFingerprint(),
            'reference' => 'FIXTURE',
            'expires_at' => $expiresAt,
        ]);

        return $user->fresh(['activationApproval']);
    }

    private function payload(User $target, ?CarbonInterface $expiresAt = null): array
    {
        return [
            'approval_id' => $target->activationApproval->id,
            'reason' => 'continuity_review',
            'expires_at' => ($expiresAt ?? now('UTC')->addDays(3))->toIso8601String(),
        ];
    }

    private function renewalUrl(User $user): string
    {
        return "/api/users/{$user->id}/activation-approval/renewal";
    }
}
