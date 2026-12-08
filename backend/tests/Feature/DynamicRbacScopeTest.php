<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\Sector;
use App\Models\User;
use App\Support\PermissionCatalog;
use App\Support\RoleNames;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * CR-01 y CR-03: el alcance y las acciones administrativas dependen de permisos
 * asignables desde el panel, no del nombre del rol.
 */
class DynamicRbacScopeTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'ClaveInicial-2026';

    private User $administrator;

    private Organization $organization;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeader('Origin', 'http://localhost:5173');
        $this->seed(RolePermissionSeeder::class);
        $this->administrator = User::factory()->create();
        $this->administrator->assignRole(RoleNames::ADMINISTRATOR);
        $sector = Sector::query()->create(['code' => 'RBAC', 'name' => 'Territorio sintético RBAC']);
        $this->organization = Organization::query()->create(['name' => 'Jardín sintético', 'type' => 'jardin_infantil', 'sector_id' => $sector->id]);
    }

    public function test_base_roles_carry_scope_permissions_instead_of_hard_coded_names(): void
    {
        $this->assertContains(PermissionCatalog::SCOPE_ORGANIZATION, PermissionCatalog::ROLE_PERMISSIONS[RoleNames::MANAGER]);
        $this->assertContains(PermissionCatalog::SCOPE_DELIVERY_POINT, PermissionCatalog::ROLE_PERMISSIONS[RoleNames::DELIVERER]);
        $this->assertSame([], array_intersect(PermissionCatalog::SCOPES, PermissionCatalog::ROLE_PERMISSIONS[RoleNames::ADMINISTRATOR]));

        $this->actingAs($this->administrator);
        $this->getJson('/api/me')->assertOk()->assertJsonPath('data.scopes', []);
    }

    public function test_new_organization_type_role_works_without_code_changes(): void
    {
        $this->actingAs($this->administrator);
        $this->postJson('/api/roles', ['name' => 'Educadora de jardín', 'permissions' => [
            PermissionCatalog::SCOPE_ORGANIZATION, 'campaign_registrations.create', 'campaign_registrations.view',
            'children.view', 'campaigns.view',
        ]])->assertCreated();

        $this->postJson('/api/users', $this->account('educadora@example.test', 'Educadora de jardín'))
            ->assertUnprocessable()->assertJsonValidationErrors('organization_id');
        $this->postJson('/api/users', $this->account('educadora@example.test', 'Educadora de jardín') + ['organization_id' => $this->organization->id])
            ->assertCreated();

        $educator = User::query()->where('email', 'educadora@example.test')->sole();
        $this->assertTrue($educator->requiresOrganizationForRegistration());
        $this->assertTrue($educator->authorizedOrganizations()->whereKey($this->organization->id)->exists());

        $educator->forceFill(['must_change_password' => false])->save();
        $this->actingAs($educator->fresh());
        $this->getJson('/api/me')->assertOk()->assertJsonPath('data.scopes', [PermissionCatalog::SCOPE_ORGANIZATION]);
        $this->getJson('/api/portal/rejections')->assertOk();
        $this->getJson('/api/dashboard/summary')->assertForbidden();
        $this->getJson('/api/users')->assertForbidden();
    }

    public function test_supervisor_role_can_create_territorial_accounts_but_not_administrators(): void
    {
        $this->actingAs($this->administrator);
        $this->postJson('/api/roles', ['name' => 'Supervisor', 'permissions' => [
            'users.view', 'users.create', 'users.update', 'organizations.manage',
            'children.view', 'children.directory.view', 'children.create', 'children.update',
            'campaigns.view', 'sectors.view', 'delivery_points.view',
            'campaign_registrations.view', 'campaign_registrations.create', 'inventory.manage',
            'deliveries.register', 'deliveries.evidence.upload',
        ]])->assertCreated();
        $supervisor = User::factory()->create();
        $supervisor->assignRole('Supervisor');

        $this->actingAs($supervisor);
        $this->getJson('/api/role-options')->assertOk()
            ->assertJsonFragment(['name' => RoleNames::MANAGER, 'scopes' => [PermissionCatalog::SCOPE_ORGANIZATION]]);
        $this->getJson('/api/roles')->assertForbidden();
        $this->postJson('/api/users', $this->account('jjvv@example.test', RoleNames::MANAGER) + ['organization_id' => $this->organization->id])
            ->assertCreated()->assertJsonPath('data.must_change_password', true);
        $this->postJson('/api/users', $this->account('admin2@example.test', RoleNames::ADMINISTRATOR))
            ->assertUnprocessable()->assertJsonValidationErrors('roles');
        $this->assertDatabaseMissing('users', ['email' => 'admin2@example.test']);
    }

    public function test_permission_changes_in_the_panel_take_effect_for_scoped_roles(): void
    {
        $manager = User::factory()->create();
        $manager->assignRole(RoleNames::MANAGER);
        $this->organization->memberships()->create(['user_id' => $manager->id, 'granted_by' => $this->administrator->id, 'granted_at' => now()]);

        $this->actingAs($manager);
        $this->getJson('/api/portal/registration-options')->assertOk();

        $role = Role::findByName(RoleNames::MANAGER, 'web');
        $this->actingAs($this->administrator);
        $remaining = $role->permissions->pluck('name')->reject(fn (string $name): bool => $name === 'campaign_registrations.create')->values()->all();
        $this->putJson("/api/roles/{$role->id}/permissions", ['permissions' => $remaining])->assertOk();

        $this->actingAs($manager->fresh());
        $this->getJson('/api/portal/registration-options')->assertForbidden();
    }

    public function test_municipal_reports_depend_on_permission_not_role_name(): void
    {
        $this->actingAs($this->administrator);
        $this->postJson('/api/roles', ['name' => 'Analista municipal', 'permissions' => ['reports.view', 'campaigns.view', 'reports.municipal']])->assertCreated();
        $analyst = User::factory()->create();
        $analyst->assignRole('Analista municipal');

        $this->actingAs($analyst);
        $this->getJson('/api/dashboard/summary')->assertOk();

        $plain = User::factory()->create();
        $plain->syncPermissions(['reports.view', 'campaigns.view']);
        $this->actingAs($plain);
        $this->getJson('/api/dashboard/summary')->assertForbidden();
    }

    private function account(string $email, string $role): array
    {
        return ['name' => 'Cuenta sintética', 'email' => $email, 'roles' => [$role],
            'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD];
    }
}
