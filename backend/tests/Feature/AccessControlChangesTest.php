<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Organization;
use App\Models\Sector;
use App\Models\User;
use App\Support\RoleNames;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpFoundation\Cookie;
use Tests\TestCase;

/** CR-02 (cambio obligatorio de contraseña) y CR-03 (roles dinámicos). */
class AccessControlChangesTest extends TestCase
{
    use RefreshDatabase;

    private const INITIAL_PASSWORD = 'ClaveInicial2026';

    private const NEW_PASSWORD = 'Nueva-Clave-Segura-2026';

    private User $administrator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeader('Origin', 'http://localhost:5173');
        $this->seed(RolePermissionSeeder::class);
        $this->administrator = User::factory()->create(['password' => 'TestPassword123']);
        $this->administrator->assignRole(RoleNames::ADMINISTRATOR);
        $this->loginAs($this->administrator->email, 'TestPassword123');
    }

    public function test_existing_accounts_are_not_forced_to_change_their_password(): void
    {
        $this->getJson('/api/me')->assertOk()->assertJsonPath('data.must_change_password', false);
        $this->getJson('/api/users')->assertOk();
    }

    public function test_new_account_is_blocked_until_it_sets_a_secure_password(): void
    {
        $user = $this->createAccount('encargado@example.test', RoleNames::MANAGER);
        $this->assertTrue($user->must_change_password);

        $this->loginAs($user->email, self::INITIAL_PASSWORD);
        $this->getJson('/api/me')->assertOk()->assertJsonPath('data.must_change_password', true);
        $this->getJson('/api/campaigns')->assertForbidden()->assertJsonPath('code', 'password_change_required');
        $this->getJson('/api/portal/registration-options')->assertForbidden()->assertJsonPath('code', 'password_change_required');

        $this->putJson('/api/password', $this->passwordPayload('ClaveEquivocada1', self::NEW_PASSWORD))
            ->assertUnprocessable()->assertJsonValidationErrors('current_password');
        // El límite es de 5 intentos por minuto: se prueban 4 rechazos y luego el cambio válido.
        foreach (['sinmayusculas-2026', 'SinSimbolos2026x'] as $weak) {
            $this->putJson('/api/password', $this->passwordPayload(self::INITIAL_PASSWORD, $weak))
                ->assertUnprocessable()->assertJsonValidationErrors('password');
        }
        $this->putJson('/api/password', $this->passwordPayload(self::INITIAL_PASSWORD, self::INITIAL_PASSWORD))
            ->assertUnprocessable()->assertJsonValidationErrors('password');

        $changed = $this->putJson('/api/password', $this->passwordPayload(self::INITIAL_PASSWORD, self::NEW_PASSWORD))
            ->assertOk()->assertJsonPath('data.must_change_password', false);
        // El cambio regenera la sesión: el navegador recibe una cookie nueva y la anterior deja de servir.
        $this->getJson('/api/me')->assertUnauthorized();
        $this->useSession($changed->getCookie(config('session.cookie'), false));

        $this->assertFalse($user->fresh()->must_change_password);
        $this->getJson('/api/me')->assertOk()->assertJsonPath('data.must_change_password', false);
        $this->getJson('/api/portal/registration-options')->assertJsonMissingPath('code');
        $this->assertTrue(ActivityLog::query()->where('event', 'auth.password_changed')->where('actor_user_id', $user->id)->exists());

        $this->loginAs($user->email, self::NEW_PASSWORD);
        $this->getJson('/api/me')->assertOk()->assertJsonPath('data.must_change_password', false);
    }

    public function test_administrator_can_create_assign_rename_and_delete_a_dynamic_role(): void
    {
        $created = $this->postJson('/api/roles', ['name' => 'Jardín Infantil', 'permissions' => ['campaigns.view', 'children.view']])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Jardín Infantil')
            ->assertJsonPath('data.system', false);
        $this->assertEqualsCanonicalizing(['campaigns.view', 'children.view'], $created->json('data.permissions'));
        $role = Role::findByName('Jardín Infantil', 'web');

        $this->postJson('/api/roles', ['name' => 'Jardín Infantil', 'permissions' => []])
            ->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->postJson('/api/roles', ['name' => '<script>', 'permissions' => []])
            ->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->postJson('/api/roles', ['name' => 'Rol inválido', 'permissions' => ['permiso.inexistente']])
            ->assertUnprocessable()->assertJsonValidationErrors('permissions.0');

        $user = $this->createAccount('jardin@example.test', 'Jardín Infantil');
        $this->assertTrue($user->hasRole('Jardín Infantil'));

        $this->putJson("/api/roles/{$role->id}/permissions", ['permissions' => ['campaigns.view', 'reports.view']])
            ->assertOk()->assertJsonPath('data.users_count', 1);
        $this->assertTrue($user->fresh()->hasPermissionTo('reports.view'));

        $this->patchJson("/api/roles/{$role->id}", ['name' => 'Jardines Infantiles'])
            ->assertOk()->assertJsonPath('data.name', 'Jardines Infantiles');
        $this->deleteJson("/api/roles/{$role->id}")->assertUnprocessable()->assertJsonValidationErrors('role');

        $sector = Sector::query()->create(['code' => 'CR03', 'name' => 'Territorio sintético CR-03']);
        $organization = Organization::query()->create(['name' => 'JJVV sintética CR-03', 'type' => 'junta_vecinos', 'sector_id' => $sector->id]);
        $this->putJson("/api/users/{$user->id}/roles", ['roles' => [RoleNames::MANAGER]])->assertUnprocessable()->assertJsonValidationErrors('organization_id');
        $this->putJson("/api/users/{$user->id}/roles", ['roles' => [RoleNames::MANAGER], 'organization_id' => $organization->id])->assertOk();
        $this->deleteJson("/api/roles/{$role->id}")->assertNoContent();
        $this->assertNull(Role::query()->find($role->id));

        foreach (['role.created', 'role.permissions_changed', 'role.renamed', 'role.deleted'] as $event) {
            $this->assertTrue(ActivityLog::query()->where('event', $event)->exists(), $event);
        }
        $audit = ActivityLog::query()->where('event', 'role.created')->sole();
        $this->assertSame('Jardín Infantil', $audit->metadata['name']);
    }

    public function test_base_roles_cannot_be_renamed_or_deleted_and_list_includes_dynamic_roles(): void
    {
        Role::create(['name' => 'Supervisor territorial', 'guard_name' => 'web']);

        $roles = collect($this->getJson('/api/roles')->assertOk()->json('data'))->keyBy('name');
        $this->assertTrue($roles['Administrador']['protected']);
        $this->assertTrue($roles['Encargado']['system']);
        $this->assertFalse($roles['Coordinador']['assignable']);
        $this->assertFalse($roles['Supervisor territorial']['system']);

        $manager = Role::findByName(RoleNames::MANAGER, 'web');
        $this->patchJson("/api/roles/{$manager->id}", ['name' => 'Otro nombre'])->assertUnprocessable()->assertJsonValidationErrors('role');
        $this->deleteJson("/api/roles/{$manager->id}")->assertUnprocessable()->assertJsonValidationErrors('role');
        $this->postJson('/api/users', $this->accountPayload('coordinador@example.test', RoleNames::COORDINATOR))
            ->assertUnprocessable()->assertJsonValidationErrors('roles.0');
    }

    public function test_cr01_there_is_no_public_self_registration_and_territorial_accounts_need_their_organization(): void
    {
        $this->useSession();
        $this->postJson('/api/register', ['email' => 'nuevo@example.test'])->assertNotFound();
        $this->postJson('/api/users', $this->accountPayload('nuevo@example.test', RoleNames::MANAGER))->assertUnauthorized();
        $this->assertFalse(User::query()->where('email', 'nuevo@example.test')->exists());

        $deliverer = User::factory()->create(['password' => 'TestPassword123']);
        $deliverer->assignRole(RoleNames::DELIVERER);
        $this->loginAs($deliverer->email, 'TestPassword123');
        $this->postJson('/api/users', $this->accountPayload('nuevo@example.test', RoleNames::MANAGER))->assertForbidden();

        // Un Encargado sin junta de vecinos asignada no recibe organizaciones para inscribir.
        $manager = User::factory()->create(['password' => 'TestPassword123']);
        $manager->assignRole(RoleNames::MANAGER);
        $this->loginAs($manager->email, 'TestPassword123');
        $this->getJson('/api/portal/registration-options')->assertOk()
            ->assertJsonPath('organization_required', true)
            ->assertJsonPath('organizations', []);
    }

    public function test_password_reset_by_administration_forces_a_new_change(): void
    {
        $user = User::factory()->create(['password' => 'TestPassword123']);
        $user->assignRole(RoleNames::DELIVERER);

        $this->putJson("/api/users/{$this->administrator->id}/password", ['password' => self::INITIAL_PASSWORD, 'password_confirmation' => self::INITIAL_PASSWORD])
            ->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->putJson("/api/users/{$user->id}/password", ['password' => self::INITIAL_PASSWORD, 'password_confirmation' => self::INITIAL_PASSWORD])
            ->assertNoContent();

        $this->assertTrue($user->fresh()->must_change_password);
        $this->assertTrue(ActivityLog::query()->where('event', 'user.password_reset_by_admin')->where('subject_id', $user->id)->exists());

        $this->loginAs($user->email, self::INITIAL_PASSWORD);
        $this->getJson('/api/me')->assertOk()->assertJsonPath('data.must_change_password', true);
        $this->getJson('/api/campaigns')->assertForbidden()->assertJsonPath('code', 'password_change_required');
        $this->putJson("/api/users/{$this->administrator->id}/password", ['password' => self::INITIAL_PASSWORD, 'password_confirmation' => self::INITIAL_PASSWORD])
            ->assertForbidden();
    }

    public function test_only_accounts_with_permission_management_can_change_roles(): void
    {
        $manager = User::factory()->create(['password' => 'TestPassword123']);
        $manager->assignRole(RoleNames::MANAGER);
        $this->loginAs($manager->email, 'TestPassword123');

        $this->getJson('/api/roles')->assertForbidden();
        $this->postJson('/api/roles', ['name' => 'Intento', 'permissions' => []])->assertForbidden();
        $this->assertFalse(Role::query()->where('name', 'Intento')->exists());
    }

    private function createAccount(string $email, string $role): User
    {
        $this->postJson('/api/users', $this->accountPayload($email, $role))->assertCreated()
            ->assertJsonPath('data.must_change_password', true);

        return User::query()->where('email', $email)->sole();
    }

    private function accountPayload(string $email, string $role): array
    {
        return [
            'name' => 'Cuenta de prueba', 'email' => $email, 'roles' => [$role],
            'password' => self::INITIAL_PASSWORD, 'password_confirmation' => self::INITIAL_PASSWORD,
        ] + ($role === RoleNames::MANAGER ? ['organization_id' => $this->organization()->id] : []);
    }

    private function organization(): Organization
    {
        $sector = Sector::query()->firstOrCreate(['code' => 'CR01'], ['name' => 'Territorio sintético CR-01']);

        return Organization::query()->firstOrCreate(['name' => 'Junta sintética CR-01'], ['type' => 'junta_vecinos', 'sector_id' => $sector->id]);
    }

    private function passwordPayload(string $current, string $password): array
    {
        return ['current_password' => $current, 'password' => $password, 'password_confirmation' => $password];
    }

    private function loginAs(string $email, string $password): void
    {
        $this->useSession();
        $response = $this->postJson('/api/login', ['email' => $email, 'password' => $password])->assertOk();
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
