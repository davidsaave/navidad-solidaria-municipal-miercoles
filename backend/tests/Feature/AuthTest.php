<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Notifications\ResetPassword as ResetPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeader('Origin', 'http://localhost:5173');
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_csrf_cookie_endpoint_is_available(): void
    {
        $this->get('/sanctum/csrf-cookie')->assertNoContent();
    }

    public function test_active_user_can_log_in_and_read_their_profile(): void
    {
        $user = User::factory()->create(['password' => 'TestPassword123']);

        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'TestPassword123',
        ])->assertOk()->assertJsonPath('data.email', $user->email);

        $this->assertAuthenticatedAs($user, 'web');
        $this->getJson('/api/me')->assertOk()->assertJsonPath('data.is_active', true);
    }

    public function test_invalid_credentials_are_rejected(): void
    {
        $user = User::factory()->create();

        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'incorrect-password',
        ])->assertUnprocessable()->assertJsonValidationErrors('email');
    }

    public function test_inactive_user_cannot_log_in(): void
    {
        $user = User::factory()->create([
            'password' => 'TestPassword123',
            'is_active' => false,
        ]);

        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'TestPassword123',
        ])->assertUnprocessable()->assertJsonValidationErrors('email');

        $this->assertGuest('web');
    }

    public function test_logout_invalidates_authentication(): void
    {
        $user = User::factory()->create(['password' => 'TestPassword123']);

        $login = $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'TestPassword123',
        ])->assertOk();
        $cookie = $login->getCookie(config('session.cookie'), false);
        $this->assertNotNull($cookie);

        $this->withCookie($cookie->getName(), $cookie->getValue())
            ->postJson('/api/logout')
            ->assertNoContent();

        $this->assertGuest('web');
    }

    public function test_protected_profile_requires_authentication(): void
    {
        $this->getJson('/api/me')->assertUnauthorized();
    }

    public function test_password_recovery_response_does_not_disclose_account_existence(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $existing = $this->postJson('/api/forgot-password', ['email' => $user->email]);
        $missing = $this->postJson('/api/forgot-password', ['email' => 'missing@example.test']);

        $existing->assertAccepted()->assertExactJson($missing->json());
        Notification::assertSentTo($user, ResetPasswordNotification::class);
    }

    public function test_reset_password_rejects_invalid_tokens(): void
    {
        $user = User::factory()->create();

        $this->postJson('/api/reset-password', [
            'email' => $user->email,
            'token' => 'invalid-token',
            'password' => 'New-Password123',
            'password_confirmation' => 'New-Password123',
        ])->assertUnprocessable()->assertJsonValidationErrors('email');
    }

    public function test_reset_password_requires_a_secure_password(): void
    {
        $user = User::factory()->create();

        // CR-02: sin símbolo no cumple la regla segura.
        $this->postJson('/api/reset-password', [
            'email' => $user->email,
            'token' => 'invalid-token',
            'password' => 'NewPassword123',
            'password_confirmation' => 'NewPassword123',
        ])->assertUnprocessable()->assertJsonValidationErrors('password');
    }
}
