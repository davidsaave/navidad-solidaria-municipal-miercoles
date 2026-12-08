<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\DeliveryPoint;
use App\Models\Organization;
use App\Models\Sector;
use App\Models\User;
use App\Support\RoleNames;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpFoundation\Cookie;
use Tests\TestCase;

class UserAdministrationTest extends TestCase
{
    use RefreshDatabase;

    private User $administrator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeader('Origin', 'http://localhost:5173');
        $this->seed(RolePermissionSeeder::class);
        $this->administrator = User::factory()->create(['password' => 'TestPassword123']);
        $this->administrator->assignRole(RoleNames::ADMINISTRATOR);
        $this->loginAs($this->administrator);
    }

    public function test_admin_can_create_a_user_without_returning_a_password(): void
    {
        $payload = $this->accountPayload();
        $payload['password_confirmation'] = $payload['password'] = Hash::make($payload['password']);
        $response = $this->postJson('/api/users', $payload)->assertCreated()
            ->assertJsonPath('data.email', $payload['email'])
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.can_sign_in', true)
            ->assertJsonPath('data.activation_review_required', false)
            ->assertJsonMissingPath('data.password')
            ->assertJsonMissingPath('data.password_confirmation');

        $user = User::where('email', $payload['email'])->sole();
        $hash = $user->getRawOriginal('password');
        $this->assertTrue(Hash::check($payload['password'], $hash));
        $this->assertStringNotContainsString($payload['password'], $response->getContent());
        $this->assertStringNotContainsString($hash, $response->getContent());
        $this->assertTrue($user->hasRole(RoleNames::MANAGER));
        $audit = DB::table('activity_logs')->where('event', 'user.created')->orderByDesc('id')->first();
        $this->assertNotNull($audit);
        $this->assertStringNotContainsString($payload['password'], json_encode($audit));
        $this->assertStringNotContainsString($hash, json_encode($audit));

        $this->patchJson("/api/users/{$user->id}", ['name' => 'Nombre revisado', 'password' => ''])
            ->assertOk()->assertJsonMissingPath('data.password');
        $this->assertSame($hash, $user->fresh()->getRawOriginal('password'));
    }

    public function test_creation_validates_password_and_does_not_duplicate_email(): void
    {
        $payload = $this->accountPayload();
        foreach ([
            ['', '', 'password'],
            ['Short123', 'Short123', 'password'],
            [$payload['password'], 'Una confirmación diferente 1', 'password'],
            [$payload['password'], '', 'password_confirmation'],
            [str_repeat('á', 38).'7', str_repeat('á', 38).'7', 'password'],
        ] as [$password, $confirmation, $field]) {
            $this->postJson('/api/users', array_replace($payload, [
                'password' => $password,
                'password_confirmation' => $confirmation,
            ]))->assertUnprocessable()->assertJsonValidationErrors($field);
        }

        $this->postJson('/api/users', $payload)->assertCreated();
        $this->postJson('/api/users', $payload)->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->assertSame(1, User::where('email', $payload['email'])->count());
    }

    public function test_deliverer_account_is_active_on_creation_and_deactivation_blocks_it(): void
    {
        $sector = Sector::query()->create(['code' => 'E1-USERS', 'name' => 'Sector usuarios']);
        $point = DeliveryPoint::query()->create(['sector_id' => $sector->id, 'code' => 'E1-P1', 'name' => 'Punto uno']);
        $secondPoint = DeliveryPoint::query()->create(['sector_id' => $sector->id, 'code' => 'E1-P2', 'name' => 'Punto dos']);
        $payload = $this->accountPayload(RoleNames::DELIVERER);
        $this->postJson('/api/users', $payload)->assertUnprocessable()->assertJsonValidationErrors('delivery_point_id');
        $id = $this->postJson('/api/users', $payload + ['delivery_point_id' => $point->id])->assertCreated()
            ->assertJsonPath('data.delivery_point_id', $point->id)
            ->assertJsonPath('data.can_sign_in', true)->json('data.id');
        $this->putJson("/api/users/{$id}/delivery-point", ['delivery_point_id' => $secondPoint->id])
            ->assertOk()->assertJsonPath('data.delivery_point_id', $secondPoint->id);
        $this->assertDatabaseHas('activity_logs', ['event' => 'user.delivery_point_changed', 'subject_id' => $id]);
        $this->postJson('/api/logout')->assertNoContent();

        $login = ['email' => $payload['email'], 'password' => $payload['password']];
        $this->useSession();
        $this->postJson('/api/login', array_replace($login, ['password' => 'Una clave incorrecta 1']))->assertUnprocessable();
        $this->useSession();
        $response = $this->postJson('/api/login', $login)->assertOk()
            ->assertJsonPath('data.roles', $payload['roles'])->assertJsonPath('data.delivery_point_id', $secondPoint->id);
        $cookie = $response->getCookie(config('session.cookie'), false);
        $this->assertNotNull($cookie);
        $this->useSession($cookie);
        $this->getJson('/api/users')->assertForbidden();

        $this->loginAs($this->administrator);
        $this->patchJson("/api/users/{$id}/status", ['is_active' => false])->assertOk()->assertJsonPath('data.can_sign_in', false);
        $this->useSession($cookie);
        $this->getJson('/api/me')->assertUnauthorized();
        $this->useSession();
        $this->postJson('/api/login', $login)->assertUnprocessable();

        $this->loginAs($this->administrator);
        $this->patchJson("/api/users/{$id}/status", ['is_active' => true])->assertOk()->assertJsonPath('data.can_sign_in', true);
        $this->useSession();
        $this->postJson('/api/login', $login)->assertOk();
    }

    public function test_manager_can_be_created_with_an_active_organization(): void
    {
        $sector = Sector::query()->create(['code' => 'E1-ORG', 'name' => 'Sector organizaciones']);
        $organization = Organization::query()->create(['sector_id' => $sector->id, 'name' => 'Junta vecinal uno', 'type' => 'junta_vecinos']);
        $inactive = Organization::query()->create(['sector_id' => $sector->id, 'name' => 'Junta inactiva', 'type' => 'junta_vecinos', 'is_active' => false]);
        $payload = $this->accountPayload();

        $this->postJson('/api/users', array_replace($payload, ['organization_id' => $inactive->id]))
            ->assertUnprocessable()->assertJsonValidationErrors('organization_id');
        $this->postJson('/api/users', array_replace($payload, ['roles' => [RoleNames::ADMINISTRATOR], 'organization_id' => $organization->id]))
            ->assertUnprocessable()->assertJsonValidationErrors('organization_id');

        $id = $this->postJson('/api/users', array_replace($payload, ['organization_id' => $organization->id]))->assertCreated()
            ->assertJsonPath('data.can_sign_in', true)->json('data.id');
        $this->assertDatabaseHas('organization_memberships', [
            'user_id' => $id, 'organization_id' => $organization->id, 'granted_by' => $this->administrator->id,
        ]);
        $this->assertDatabaseHas('activity_logs', ['event' => 'organization.membership_granted', 'actor_user_id' => $this->administrator->id]);
        $this->assertDatabaseHas('activity_logs', ['event' => 'user.created', 'subject_id' => $id]);
    }

    public function test_creation_preserves_role_grants_and_rejects_privilege_escalation(): void
    {
        foreach ([RoleNames::ADMINISTRATOR, RoleNames::MANAGER] as $index => $role) {
            $email = "role-{$index}@example.test";
            $this->postJson('/api/users', array_replace($this->accountPayload($role), [
                'email' => $email,
            ]))->assertCreated()->assertJsonPath('data.roles', [$role]);
        }
        $this->postJson('/api/users', array_replace($this->accountPayload(), ['roles' => [RoleNames::COORDINATOR]]))
            ->assertUnprocessable()->assertJsonValidationErrors('roles.0');

        $payload = $this->accountPayload();
        $this->postJson('/api/users', array_replace($payload, [
            'roles' => [RoleNames::ADMINISTRATOR], 'permissions' => ['campaign_registrations.create'],
        ]))->assertUnprocessable()->assertJsonValidationErrors('permissions');
        $this->assertDatabaseMissing('users', ['email' => $payload['email']]);
        $this->loginAs(tap(User::factory()->create(['password' => 'TestPassword123']),
            fn (User $user) => $user->assignRole(RoleNames::COORDINATOR)));
        $this->postJson('/api/users', $payload)->assertForbidden();
    }

    private function accountPayload(string $role = RoleNames::MANAGER): array
    {
        $password = bin2hex(random_bytes(16)).' 7A';

        // CR-01: el Encargado se crea asociado a su organización.
        return [
            'name' => 'Encargado de punto', 'email' => 'manager@example.test',
            'roles' => [$role], 'password' => $password, 'password_confirmation' => $password,
        ] + ($role === RoleNames::MANAGER ? ['organization_id' => $this->defaultOrganization()->id] : []);
    }

    private function defaultOrganization(): Organization
    {
        $sector = Sector::query()->firstOrCreate(['code' => 'CR01-USERS'], ['name' => 'Sector sintético CR-01']);

        return Organization::query()->firstOrCreate(['name' => 'Junta sintética CR-01'], ['sector_id' => $sector->id, 'type' => 'junta_vecinos']);
    }

    public function test_coordinator_cannot_assign_roles_or_manage_users(): void
    {
        $coordinator = User::factory()->create(['password' => 'TestPassword123']);
        $coordinator->assignRole(RoleNames::COORDINATOR);
        $target = User::factory()->create();

        $this->loginAs($coordinator);

        $this->putJson("/api/users/{$target->id}/roles", ['roles' => [RoleNames::ADMINISTRATOR]])
            ->assertForbidden();
    }

    public function test_user_cannot_assign_roles_to_themselves(): void
    {
        $this->putJson("/api/users/{$this->administrator->id}/roles", ['roles' => [RoleNames::ADMINISTRATOR]])
            ->assertUnprocessable();
    }

    public function test_last_active_administrator_cannot_be_deactivated(): void
    {
        $this->patchJson("/api/users/{$this->administrator->id}/status", ['is_active' => false])
            ->assertUnprocessable();

        $this->assertDatabaseHas('users', ['id' => $this->administrator->id, 'is_active' => true]);
    }

    public function test_last_active_administrator_cannot_be_demoted(): void
    {
        $this->putJson("/api/users/{$this->administrator->id}/roles", ['roles' => [RoleNames::COORDINATOR]])
            ->assertUnprocessable();

        $this->assertTrue($this->administrator->fresh()->hasRole(RoleNames::ADMINISTRATOR));
    }

    public function test_administrator_role_permissions_are_immutable(): void
    {
        $role = Role::findByName(RoleNames::ADMINISTRATOR, 'web');

        $this->putJson("/api/roles/{$role->id}/permissions", ['permissions' => ['users.view']])
            ->assertUnprocessable();
    }

    public function test_user_list_validates_pagination_limits(): void
    {
        $this->getJson('/api/users?per_page=1000')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('per_page');
    }

    public function test_retiring_user_preserves_history_and_blocks_existing_sessions_and_login(): void
    {
        $target = User::factory()->create(['password' => 'TestPassword123']);
        $target->assignRole(RoleNames::MANAGER);
        $historical = ActivityLog::query()->create(['actor_user_id' => $target->id, 'event' => 'auth.login_succeeded', 'metadata' => []]);
        $this->useSession();
        $session = $this->postJson('/api/login', ['email' => $target->email, 'password' => 'TestPassword123'])
            ->assertOk()->getCookie(config('session.cookie'), false);
        $this->assertNotNull($session);
        $url = '/api/users/'.$target->id;
        $this->useSession($session);
        $this->deleteJson('/api/users/'.$this->administrator->id)->assertForbidden();

        $this->loginAs($this->administrator);
        $this->deleteJson('/api/users/'.$this->administrator->id)->assertUnprocessable()->assertJsonValidationErrors('user');
        $this->deleteJson($url)->assertNoContent();
        $this->getJson($url)->assertNotFound();
        $this->patchJson($url.'/status', ['is_active' => true])->assertNotFound();
        $this->getJson('/api/users?search='.$target->email)->assertOk()->assertJsonCount(0, 'data');
        $this->assertNotNull($target->fresh()->deleted_at);
        $this->assertSame($target->id, $historical->fresh()->actor->id);
        $this->assertDatabaseHas('activity_logs', ['event' => 'user.deleted', 'subject_id' => $target->id, 'actor_user_id' => $this->administrator->id]);

        $this->useSession($session);
        $this->getJson('/api/me')->assertUnauthorized();
        $this->useSession();
        $this->postJson('/api/login', ['email' => $target->email, 'password' => 'TestPassword123'])->assertUnprocessable();
    }

    public function test_individual_approval_of_a_legacy_account_does_not_require_reference(): void
    {
        $target = User::factory()->create(['is_active' => false]);
        $target->forceFill(['activation_review_required' => true])->save();
        $target->assignRole(RoleNames::MANAGER);
        $this->putJson("/api/users/{$target->id}/activation-approval", [
            'name' => $target->name, 'email' => $target->email, 'roles' => [RoleNames::MANAGER],
            'expires_at' => now()->addHour()->toISOString(),
        ])->assertCreated();
        $this->assertDatabaseHas('user_activation_approvals', ['user_id' => $target->id, 'reference' => null]);
        $this->patchJson("/api/users/{$target->id}/status", ['is_active' => true])->assertOk()->assertJsonPath('data.can_sign_in', true);
    }

    private function loginAs(User $user): void
    {
        $this->useSession();
        $response = $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'TestPassword123',
        ])->assertOk();
        $cookie = $response->getCookie(config('session.cookie'), false);

        $this->assertNotNull($cookie);
        $this->useSession($cookie);
    }

    private function useSession(?Cookie $cookie = null): void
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
