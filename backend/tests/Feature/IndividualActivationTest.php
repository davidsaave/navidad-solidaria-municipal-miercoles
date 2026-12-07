<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\User;
use App\Support\RoleNames;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Cookie;
use Tests\TestCase;

class IndividualActivationTest extends TestCase
{
    use RefreshDatabase;

    private User $administrator;

    private string $password;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeader('Origin', 'http://localhost:5173');
        $this->seed(RolePermissionSeeder::class);
        $this->administrator = User::factory()->create();
        $this->administrator->assignRole(RoleNames::ADMINISTRATOR);
        $this->password = bin2hex(random_bytes(20));
    }

    public function test_administrator_activates_a_legacy_account_directly_and_the_decision_is_audited(): void
    {
        $target = $this->historical();
        $this->attemptLogin($target)->assertUnprocessable();
        $this->actingAs($this->administrator, 'web');
        $this->setActive($target, true)->assertOk()->assertJsonPath('data.can_sign_in', true);
        $target->refresh();
        $this->assertTrue($target->is_active);
        $this->assertFalse($target->activation_review_required);
        $this->assertSame($this->administrator->id, ActivityLog::query()
            ->where('event', 'user.activation_review_released')->where('subject_id', $target->id)->sole()->actor_user_id);
        $this->assertSame($this->administrator->id, ActivityLog::query()
            ->where('event', 'user.activated')->where('subject_id', $target->id)->sole()->actor_user_id);
        $this->attemptLogin($target)->assertOk();
    }

    public function test_legacy_approval_is_revoked_when_an_administrator_releases_the_review(): void
    {
        $target = $this->historical();
        $this->actingAs($this->administrator, 'web');
        $approval = $this->approve($target)->assertCreated()->json('approval_id');
        $this->setActive($target, true)->assertOk()->assertJsonPath('data.can_sign_in', true);
        $this->assertNotNull(DB::table('user_activation_approvals')->where('id', $approval)->value('revoked_at'));
        $this->assertSame(['approval_id' => $approval], ActivityLog::query()
            ->where('event', 'user.activation_review_released')->where('subject_id', $target->id)->sole()->metadata);
    }

    public function test_an_administrator_cannot_change_the_status_of_their_own_account(): void
    {
        $this->actingAs($this->administrator, 'web');
        $this->setActive($this->administrator, false)->assertUnprocessable()->assertJsonValidationErrors('is_active');
        $this->assertTrue($this->administrator->fresh()->is_active);
    }

    public function test_expired_approval_blocks_an_existing_session_until_an_administrator_reactivates_it(): void
    {
        DB::statement("SET LOCAL TIME ZONE 'America/Mexico_City'");
        $this->freezeSecond();
        $target = $this->historical();
        $this->actingAs($this->administrator, 'web');
        $expiresAt = now()->addHour();
        $this->approve($target, ['expires_at' => $expiresAt->toIso8601String()])->assertCreated();
        $this->assertSame($expiresAt->getTimestamp(), $target->fresh()->activationApproval->expires_at->getTimestamp());
        $target->forceFill(['is_active' => true])->save();
        $profileSession = $this->loginCookie($target);
        $operationalSession = $this->loginCookie($target);
        $this->useSession($profileSession);
        $this->getJson('/api/me')->assertOk()->assertJsonPath('data.id', $target->id);
        $this->useSession($operationalSession);
        $this->getJson('/api/portal/registration-options')->assertOk();

        $this->travel(61)->minutes();
        $this->useSession($profileSession);
        $this->getJson('/api/me')->assertUnauthorized()->assertJsonPath('message', 'No autorizado.');
        $this->useSession($operationalSession);
        $this->getJson('/api/portal/registration-options')->assertUnauthorized()->assertJsonPath('message', 'No autorizado.');
        $this->attemptLogin($target)->assertUnprocessable();
        $this->actingAs($this->administrator, 'web');
        $this->setActive($target, true)->assertOk()->assertJsonPath('data.can_sign_in', true);
        $this->attemptLogin($target)->assertOk();
    }

    public function test_revocation_blocks_a_previously_authenticated_operational_session(): void
    {
        $target = $this->historical();
        $this->actingAs($this->administrator, 'web');
        $this->approve($target)->assertCreated();
        $target->forceFill(['is_active' => true])->save();
        $cookie = $this->loginCookie($target);
        $this->useSession($cookie);
        $this->getJson('/api/me')->assertOk()->assertJsonPath('data.id', $target->id);

        $this->useSession(null);
        $this->actingAs($this->administrator, 'web');
        $this->deleteJson("/api/users/{$target->id}/activation-approval")->assertNoContent();
        $this->useSession($cookie);
        $this->getJson('/api/portal/registration-options')->assertUnauthorized()->assertJsonPath('message', 'No autorizado.');
    }

    public function test_deactivation_blocks_access_and_reactivation_by_an_administrator_restores_it(): void
    {
        $target = $this->historical();
        $this->actingAs($this->administrator, 'web');
        $this->setActive($target, true)->assertOk();
        $cookie = $this->loginCookie($target);
        $this->useSession(null);
        $this->actingAs($this->administrator, 'web');
        $this->setActive($target, false)->assertOk()->assertJsonPath('data.can_sign_in', false);
        $this->useSession($cookie);
        $this->getJson('/api/me')->assertUnauthorized();
        $this->attemptLogin($target)->assertUnprocessable();
        $this->actingAs($this->administrator, 'web');
        $this->setActive($target, true)->assertOk()->assertJsonPath('data.can_sign_in', true);
        $this->attemptLogin($target)->assertOk();
        $this->assertSame(2, ActivityLog::query()->where('event', 'user.activated')->where('subject_id', $target->id)->count());
        $this->assertSame(1, ActivityLog::query()->where('event', 'user.deactivated')->where('subject_id', $target->id)->count());
    }

    public function test_inconsistent_identity_is_rejected_and_an_identity_change_by_an_administrator_keeps_access(): void
    {
        $target = $this->historical();
        $this->actingAs($this->administrator, 'web');
        $this->approve($target, ['email' => 'diferente@example.test'])->assertUnprocessable();
        $this->approve($target, ['roles' => [RoleNames::DELIVERER]])->assertUnprocessable();
        $this->approve($target)->assertCreated();
        $target->forceFill(['is_active' => true])->save();
        $this->patchJson("/api/users/{$target->id}", ['name' => 'Identidad modificada'])->assertOk()
            ->assertJsonPath('data.can_sign_in', true);
        $this->assertFalse($target->fresh()->activation_review_required);
        $this->attemptLogin($target)->assertOk();
    }

    public function test_role_change_by_an_administrator_keeps_access_and_a_direct_identity_mismatch_blocks_login(): void
    {
        $target = $this->historical();
        $this->actingAs($this->administrator, 'web');
        $this->putJson("/api/users/{$target->id}/roles", ['roles' => [RoleNames::DELIVERER]])->assertOk();
        $this->assertFalse($target->fresh()->activation_review_required);

        $legacy = $this->historical();
        $this->actingAs($this->administrator, 'web');
        $this->approve($legacy)->assertCreated();
        $legacy->forceFill(['is_active' => true])->save();
        $target = $legacy;
        $cookie = $this->loginCookie($target);
        $this->useSession($cookie);
        $this->getJson('/api/me')->assertOk()->assertJsonPath('data.id', $target->id);
        $target->fresh()->update(['email' => 'identidad-distinta@example.test']);
        $this->useSession($cookie);
        $this->getJson('/api/portal/registration-options')->assertUnauthorized()->assertJsonPath('message', 'No autorizado.');
        $this->attemptLogin($target->fresh())->assertUnprocessable();
    }

    public function test_anonymous_requests_and_switching_users_do_not_reuse_another_identity(): void
    {
        $first = User::factory()->create(['password' => $this->password]);
        $second = User::factory()->create(['password' => $this->password]);
        $firstCookie = $this->loginCookie($first);
        $secondCookie = $this->loginCookie($second);

        $this->useSession($secondCookie);
        $this->getJson('/api/me')->assertOk()->assertJsonPath('data.id', $second->id);
        $this->useSession($firstCookie);
        $this->getJson('/api/me')->assertOk()->assertJsonPath('data.id', $first->id);
        $this->useSession(null);
        $this->getJson('/api/me')->assertUnauthorized();
        $this->getJson('/api/portal/registration-options')->assertUnauthorized();
    }

    public function test_disabling_an_account_blocks_its_previously_authenticated_session(): void
    {
        $target = User::factory()->create(['password' => $this->password]);
        $target->assignRole(RoleNames::MANAGER);
        $cookie = $this->loginCookie($target);
        $this->useSession($cookie);
        $this->getJson('/api/portal/registration-options')->assertOk();

        $this->useSession(null);
        $this->actingAs($this->administrator, 'web');
        $this->setActive($target, false)->assertOk();
        $this->useSession($cookie);
        $this->getJson('/api/portal/registration-options')->assertUnauthorized()->assertJsonPath('message', 'No autorizado.');
        $this->attemptLogin($target)->assertUnprocessable();
    }

    public function test_new_account_requires_an_explicit_activation_decision(): void
    {
        $target = User::query()->create([
            'name' => 'Cuenta nueva',
            'email' => 'nueva@example.test',
            'password' => $this->password,
        ])->refresh();
        $this->assertFalse($target->is_active);
        $this->assertFalse($target->activation_review_required);
        $this->attemptLogin($target)->assertUnprocessable();
        $this->actingAs($this->administrator, 'web');
        $this->setActive($target, true)->assertOk();
        $this->attemptLogin($target)->assertOk();
    }

    public function test_an_administrator_cannot_approve_their_own_account(): void
    {
        $this->actingAs($this->administrator, 'web');
        $this->approve($this->administrator, ['roles' => [RoleNames::ADMINISTRATOR]])->assertUnprocessable();
    }

    private function historical(): User
    {
        $user = User::factory()->create(['password' => $this->password, 'is_active' => false]);
        $user->forceFill(['activation_review_required' => true])->save();
        $user->assignRole(RoleNames::MANAGER);

        return $user;
    }

    private function approve(User $user, array $override = [])
    {
        return $this->putJson("/api/users/{$user->id}/activation-approval", $override + [
            'name' => $user->name,
            'email' => $user->email,
            'roles' => [RoleNames::MANAGER],
            'reference' => 'D46-FIXTURE',
            'expires_at' => now()->addHour()->toIso8601String(),
        ]);
    }

    private function setActive(User $user, bool $active)
    {
        return $this->patchJson("/api/users/{$user->id}/status", ['is_active' => $active]);
    }

    private function attemptLogin(User $user)
    {
        $this->useSession(null);

        return $this->postJson('/api/login', ['email' => $user->email, 'password' => $this->password]);
    }

    private function loginCookie(User $user): Cookie
    {
        $login = $this->attemptLogin($user)->assertOk()->assertJsonPath('data.id', $user->id);
        $cookie = $login->getCookie(config('session.cookie'), false);
        $this->assertNotNull($cookie);

        return $cookie;
    }

    private function useSession(?Cookie $cookie): void
    {
        Auth::forgetGuards();
        Auth::shouldUse('web');
        $this->app['session.store']->flush();
        $name = config('session.cookie');
        unset($this->defaultCookies[$name], $this->unencryptedCookies[$name]);

        if ($cookie !== null) {
            $this->withUnencryptedCookie($cookie->getName(), $cookie->getValue())->withCredentials();
        }
    }
}
