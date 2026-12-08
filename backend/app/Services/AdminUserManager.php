<?php

namespace App\Services;

use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\User;
use App\Models\UserActivationApproval;
use App\Support\PermissionCatalog;
use App\Support\RoleNames;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class AdminUserManager
{
    public function __construct(private readonly ActivityLogger $activityLogger) {}

    public function create(User $actor, #[\SensitiveParameter] array $attributes, array $roleNames, array $permissionNames = [], ?int $organizationId = null, bool $mustChangePassword = false): User
    {
        return DB::transaction(function () use ($actor, $attributes, $roleNames, $permissionNames, $organizationId, $mustChangePassword): User {
            $administratorRole = $this->lockAdministratorRole();
            $actor = $this->authorizedActor($actor, 'users.create');
            if ($roleNames === [] && ! in_array('permissions.manage', $this->currentPermissions($actor), true)) {
                throw ValidationException::withMessages(['roles' => 'Solo un Administrador autorizado puede dejar una cuenta sin rol general.']);
            }

            $roles = $this->rolesForGrant($actor, $roleNames, $administratorRole);

            $user = new User([
                'name' => $attributes['name'],
                'email' => $attributes['email'],
                'password' => Hash::make($attributes['password']),
                'is_active' => true,
                'delivery_point_id' => $attributes['delivery_point_id'] ?? null,
            ]);
            $user->forceFill(['activation_review_required' => false, 'must_change_password' => $mustChangePassword])->save();
            $user->syncRoles($roles);

            $this->activityLogger->record('user.created', $actor, $user, [
                'roles' => $roles->pluck('name')->all(),
                'active' => true,
            ]);

            if ($organizationId !== null) {
                $this->grantOrganization($actor, $user, $roles, $organizationId);
            }

            if ($permissionNames !== []) {
                return $this->syncRegistrationPermissions($actor, $user, $permissionNames);
            }

            return $user->load(['roles', 'permissions']);
        });
    }

    public function update(User $actor, User $target, array $attributes): User
    {
        return DB::transaction(function () use ($actor, $target, $attributes): User {
            $this->lockAdministratorRole();
            $target = $this->lockUser($target);
            $actor = $this->authorizedActor($actor, 'users.update');
            $target->fill($attributes);
            if ($target->isDirty(['name', 'email'])) {
                $this->releaseLegacyReview($actor, $target);
            }
            $target->save();

            $this->activityLogger->record('user.updated', $actor, $target, [
                'fields' => array_keys($attributes),
            ]);

            return $target->load('roles');
        });
    }

    public function updateStatus(User $actor, User $target, bool $active): User
    {
        return DB::transaction(function () use ($actor, $target, $active): User {
            $administratorRole = $this->lockAdministratorRole();
            $target = $this->lockUser($target);
            $actor = $this->authorizedActor($actor, 'users.deactivate');
            $isAdministrator = $target->roles->contains('id', $administratorRole->id);

            if ($actor->is($target)) {
                throw ValidationException::withMessages([
                    'is_active' => 'No puedes cambiar el estado de tu propia cuenta.',
                ]);
            }

            if ($active) {
                $this->releaseLegacyReview($actor, $target);
            } elseif ($target->activation_review_required) {
                $this->invalidateLegacyApproval($actor, $target, $target->canSignIn());
            } elseif ($target->canSignIn() && $isAdministrator) {
                $this->assertAnotherActiveAdministratorExists($target);
            }

            $target->is_active = $active;
            if (! $active) {
                $target->session_generation = (int) $target->session_generation + 1;
            }
            $target->save();
            if (! $active) {
                DB::table('sessions')->where('user_id', $target->getKey())->delete();
            }

            $this->activityLogger->record($active ? 'user.activated' : 'user.deactivated', $actor, $target);

            return $target->load('roles');
        });
    }

    public function resetPassword(User $actor, User $target, #[\SensitiveParameter] string $password): void
    {
        DB::transaction(function () use ($actor, $target, $password): void {
            $target = $this->lockUser($target);
            $actor = $this->authorizedActor($actor, 'users.update');
            if ($actor->is($target)) {
                throw ValidationException::withMessages(['password' => 'Para tu propia cuenta usa el cambio de contraseña.']);
            }
            // Nadie puede tomar el control de una cuenta con más permisos que los propios.
            $this->assertActorCanGrantPermissions($actor, $target->getAllPermissions());
            $target->forceFill([
                'password' => Hash::make($password),
                'remember_token' => null,
                'session_generation' => (int) $target->session_generation + 1,
                'must_change_password' => true,
            ])->save();
            DB::table('sessions')->where('user_id', $target->getKey())->delete();
            $this->activityLogger->record('user.password_reset_by_admin', $actor, $target);
        });
    }

    public function retire(User $actor, User $target): void
    {
        DB::transaction(function () use ($actor, $target): void {
            $this->lockAdministratorRole();
            $target = $this->lockUser($target);
            $actor = $this->authorizedActor($actor, 'users.deactivate');
            if ($actor->is($target)) {
                throw ValidationException::withMessages(['user' => 'No puedes eliminar tu propia cuenta.']);
            }
            if ($target->hasRole(RoleNames::ADMINISTRATOR, 'web') && $target->canSignIn()) {
                $this->assertAnotherActiveAdministratorExists($target);
            }
            $this->invalidateLegacyApproval($actor, $target, false);
            $target->forceFill([
                'deleted_at' => now(),
                'is_active' => false,
                'remember_token' => null,
                'session_generation' => (int) $target->session_generation + 1,
            ])->save();
            DB::table('password_reset_tokens')->where('email', $target->email)->delete();
            $this->activityLogger->record('user.deleted', $actor, $target);
        }, attempts: 3);
    }

    public function approveActivation(User $actor, User $target, array $identity, CarbonInterface $expiresAt): UserActivationApproval
    {
        return DB::transaction(function () use ($actor, $target, $identity, $expiresAt): UserActivationApproval {
            $this->lockAdministratorRole();
            $target = $this->lockUser($target);
            $actor = $this->authorizedActor($actor, 'users.deactivate');
            $this->assertActivationReviewer($actor, $target);
            $reviewedRoles = collect($identity['roles'])->sort()->values()->all();
            if (! $target->activation_review_required || $target->canSignIn()
                || $target->name !== $identity['name'] || $target->email !== $identity['email']
                || $target->roles->pluck('name')->sort()->values()->all() !== $reviewedRoles
                || ! $expiresAt->isFuture()) {
                throw ValidationException::withMessages([
                    'approval' => 'La cuenta, la identidad, los roles o la vigencia no coinciden con una revisión aplicable.',
                ]);
            }

            $this->invalidateLegacyApproval($actor, $target, false);
            $target->save();
            $approval = $target->activationApproval()->create([
                'approved_by' => $actor->getKey(),
                'identity_fingerprint' => $target->activationIdentityFingerprint(),
                'reference' => $identity['reference'] ?? null,
                'expires_at' => $expiresAt,
            ]);
            $this->activityLogger->record('user.activation_approved', $actor, $target, ['approval_id' => $approval->id]);

            return $approval;
        });
    }

    public function renewActivation(User $actor, User $target, int $approvalId, string $reason, CarbonInterface $expiresAt): UserActivationApproval
    {
        return DB::transaction(function () use ($actor, $target, $approvalId, $reason, $expiresAt): UserActivationApproval {
            $role = $this->lockAdministratorRole();
            $target = $this->lockUser($target);
            $actor = $this->authorizedActor($actor, 'users.deactivate');
            $issuedAt = now('UTC');
            $this->assertActivationReviewer($actor, $target);
            $previous = $target->activationApproval;

            abort_if($previous?->id !== $approvalId, 409, 'La aprobación cambió. Actualiza el panel antes de intentar otra renovación.');

            if (! $target->activation_review_required || ! $target->roles->contains('id', $role->id)
                || ! $target->canSignIn($issuedAt) || $expiresAt->lte($previous->expires_at)) {
                throw ValidationException::withMessages([
                    'expires_at' => 'La renovación requiere una cuenta administradora habilitada, una aprobación vigente y un vencimiento posterior al actual.',
                ]);
            }

            $previous->update(['revoked_at' => $issuedAt]);
            $approval = $target->activationApproval()->make([
                'approved_by' => $actor->id,
                'identity_fingerprint' => $target->activationIdentityFingerprint(),
                'reference' => $previous->reference,
                'expires_at' => $expiresAt,
            ]);
            $approval->created_at = $issuedAt;
            $approval->save();

            $this->activityLogger->record('user.activation_renewed', $actor, $target, [
                'approval_id' => $approval->id,
                'previous_approval_id' => $previous->id,
                'reason' => $reason,
            ]);

            return $approval;
        });
    }

    public function revokeActivation(User $actor, User $target): void
    {
        DB::transaction(function () use ($actor, $target): void {
            $this->lockAdministratorRole();
            $target = $this->lockUser($target);
            $actor = $this->authorizedActor($actor, 'users.deactivate');
            $this->assertActivationReviewer($actor, $target);
            $approval = $target->activationApproval;
            if (! $target->activation_review_required || $approval === null || $approval->revoked_at !== null) {
                throw ValidationException::withMessages(['approval' => 'La cuenta no tiene una aprobación para revocar.']);
            }

            $this->invalidateLegacyApproval($actor, $target, $target->canSignIn());
            $target->save();
        });
    }

    public function syncRoles(User $actor, User $target, array $roleNames, ?int $organizationId = null): User
    {
        return DB::transaction(function () use ($actor, $target, $roleNames, $organizationId): User {
            $administratorRole = $this->lockAdministratorRole();
            $target = $this->lockUser($target);
            $actor = $this->authorizedActor($actor, 'users.assign_roles');
            if ($actor->is($target)) {
                throw ValidationException::withMessages([
                    'roles' => 'No puedes modificar tus propios roles.',
                ]);
            }

            if ($roleNames === [] && ! in_array('permissions.manage', $this->currentPermissions($actor), true)) {
                throw ValidationException::withMessages(['roles' => 'Solo un Administrador autorizado puede dejar una cuenta sin rol general.']);
            }

            if (in_array(RoleNames::COORDINATOR, $roleNames, true) && ! $target->hasRole(RoleNames::COORDINATOR, 'web')) {
                throw ValidationException::withMessages(['roles' => 'Coordinador es un rol histórico y no se puede asignar.']);
            }

            $roles = $this->rolesForGrant($actor, $roleNames, $administratorRole);

            $wasAdministrator = $target->roles->contains('id', $administratorRole->id);
            $willBeAdministrator = $roles->contains('id', $administratorRole->id);

            if ($wasAdministrator && ! $willBeAdministrator && $target->canSignIn()) {
                $this->assertAnotherActiveAdministratorExists($target);
            }

            $previousRoles = $target->roles->pluck('name')->all();
            if ($target->roles->pluck('id')->sort()->values()->all() !== $roles->pluck('id')->sort()->values()->all()) {
                $this->releaseLegacyReview($actor, $target);
                $target->save();
            }
            // CR-01: una cuenta territorial no puede quedar sin organización al cambiarle el rol.
            $needsOrganization = $roles->isNotEmpty()
                && $roles->every(fn (Role $role): bool => $role->permissions->contains('name', PermissionCatalog::SCOPE_ORGANIZATION))
                && ! $roles->contains(fn (Role $role): bool => $role->permissions->contains('name', PermissionCatalog::SCOPE_DELIVERY_POINT));
            $hasOrganization = $target->authorizedOrganizations()->exists();
            if ($needsOrganization && ! $hasOrganization && $organizationId === null) {
                throw ValidationException::withMessages(['organization_id' => 'Selecciona la organización (JJVV u otra) a la que pertenece la cuenta.']);
            }
            $target->syncRoles($roles);
            if ($needsOrganization && ! $hasOrganization) {
                $this->grantOrganization($actor, $target, $roles, $organizationId);
            }

            $this->activityLogger->record('user.roles_changed', $actor, $target, [
                'from' => $previousRoles,
                'to' => $roles->pluck('name')->all(),
            ]);

            return $target->load('roles');
        });
    }

    public function syncRegistrationPermissions(User $actor, User $target, array $names): User
    {
        return DB::transaction(function () use ($actor, $target, $names): User {
            $this->lockAdministratorRole();
            $target = $this->lockUser($target);
            $actor = $this->authorizedActor($actor, 'permissions.manage');
            abort_unless(! $actor->is($target) && ! $target->holdsPermission('permissions.manage'), 403);
            $allowed = PermissionCatalog::PORTAL;
            $permissions = Permission::query()->where('guard_name', 'web')->whereIn('name', $names)->get();
            if (array_diff($names, $allowed) || $permissions->count() !== count($names)) {
                throw ValidationException::withMessages(['permissions' => 'La selección contiene permisos no disponibles.']);
            }
            $this->assertActorCanGrantPermissions($actor, $permissions);

            $current = $target->permissions()->get();
            $previous = $current->where('guard_name', 'web')->whereIn('name', $allowed)->pluck('name')->sort()->values()->all();
            $next = $permissions->pluck('name')->sort()->values()->all();
            if ($previous !== $next) {
                $this->releaseLegacyReview($actor, $target);
                $target->save();
                $target->syncPermissions($current->reject(fn (Permission $permission): bool => $permission->guard_name === 'web' && in_array($permission->name, $allowed, true))->concat($permissions));
                $this->activityLogger->record('user.registration_permissions_changed', $actor, $target, ['from' => $previous, 'to' => $next]);
            }

            return $target->load(['roles', 'permissions']);
        });
    }

    public function syncRolePermissions(User $actor, Role $role, array $permissionNames): Role
    {
        return DB::transaction(function () use ($actor, $role, $permissionNames): Role {
            $administratorRole = $this->lockAdministratorRole();
            $role = Role::query()->where('guard_name', 'web')->lockForUpdate()->findOrFail($role->id);
            $actor = $this->authorizedActor($actor, 'permissions.manage');

            if ($role->is($administratorRole)) {
                throw ValidationException::withMessages([
                    'role' => 'Los permisos del rol Administrador están protegidos.',
                ]);
            }

            $permissions = Permission::query()
                ->where('guard_name', 'web')
                ->whereIn('name', $permissionNames)
                ->get();

            if ($permissions->count() !== count(array_unique($permissionNames))) {
                throw ValidationException::withMessages([
                    'permissions' => 'La selección contiene permisos no disponibles.',
                ]);
            }

            $this->assertActorCanGrantPermissions($actor, $permissions);
            $role->syncPermissions($permissions);

            $this->activityLogger->record('role.permissions_changed', $actor, $role, [
                'permissions' => $permissions->pluck('name')->all(),
            ]);

            return $role->load('permissions');
        });
    }

    public function createRole(User $actor, string $name, array $permissionNames): Role
    {
        return DB::transaction(function () use ($actor, $name, $permissionNames): Role {
            $this->lockAdministratorRole();
            $actor = $this->authorizedActor($actor, 'permissions.manage');
            $permissions = $this->existingPermissions($permissionNames);
            $this->assertActorCanGrantPermissions($actor, $permissions);

            $role = Role::create(['name' => $name, 'guard_name' => 'web']);
            $role->syncPermissions($permissions);
            $this->activityLogger->record('role.created', $actor, $role, [
                'name' => $name,
                'permissions' => $permissions->pluck('name')->all(),
            ]);

            return $role->load('permissions');
        });
    }

    public function renameRole(User $actor, Role $role, string $name): Role
    {
        return DB::transaction(function () use ($actor, $role, $name): Role {
            $this->lockAdministratorRole();
            $role = Role::query()->where('guard_name', 'web')->lockForUpdate()->findOrFail($role->id);
            $actor = $this->authorizedActor($actor, 'permissions.manage');
            $this->assertCustomRole($role);

            $previous = $role->name;
            if ($previous !== $name) {
                // El nombre forma parte de la huella de aprobación; cambiarlo invalida revisiones pendientes.
                $role->update(['name' => $name]);
                $this->activityLogger->record('role.renamed', $actor, $role, ['from' => $previous, 'name' => $name]);
            }

            return $role->load('permissions');
        });
    }

    public function deleteRole(User $actor, Role $role): void
    {
        DB::transaction(function () use ($actor, $role): void {
            $this->lockAdministratorRole();
            $role = Role::query()->where('guard_name', 'web')->lockForUpdate()->findOrFail($role->id);
            $actor = $this->authorizedActor($actor, 'permissions.manage');
            $this->assertCustomRole($role);

            // Cuenta también las cuentas retiradas: conservan su historial con el rol.
            $assigned = DB::table(config('permission.table_names.model_has_roles'))
                ->where('role_id', $role->id)->where('model_type', (new User)->getMorphClass())->exists();
            if ($assigned) {
                throw ValidationException::withMessages([
                    'role' => 'El rol tiene cuentas asignadas. Reasígnalas antes de eliminarlo.',
                ]);
            }

            $this->activityLogger->record('role.deleted', $actor, $role, ['name' => $role->name]);
            $role->delete();
        });
    }

    private function assertCustomRole(Role $role): void
    {
        if (in_array($role->name, RoleNames::ALL, true)) {
            throw ValidationException::withMessages([
                'role' => 'Los roles base del sistema no se pueden renombrar ni eliminar; solo ajustar sus permisos.',
            ]);
        }
    }

    private function existingPermissions(array $permissionNames): EloquentCollection
    {
        $permissions = Permission::query()->where('guard_name', 'web')->whereIn('name', $permissionNames)->get();

        if ($permissions->count() !== count(array_unique($permissionNames))) {
            throw ValidationException::withMessages([
                'permissions' => 'La selección contiene permisos no disponibles.',
            ]);
        }

        return $permissions;
    }

    private function assertActorCanGrantPermissions(User $actor, EloquentCollection $permissions): void
    {
        // Los permisos de alcance restringen a la cuenta que los recibe, así que concederlos no amplía privilegios.
        if ($permissions->pluck('name')->diff([...$this->currentPermissions($actor), ...PermissionCatalog::SCOPES])->isNotEmpty()) {
            throw ValidationException::withMessages([
                'permissions' => 'No puedes conceder permisos que no posees.',
            ]);
        }
    }

    private function rolesForGrant(User $actor, array $roleNames, Role $administratorRole): EloquentCollection
    {
        $roleNames = array_values(array_unique($roleNames));

        $roles = Role::query()
            ->with('permissions')
            ->where('guard_name', 'web')
            ->whereIn('name', $roleNames)
            ->get();

        if ($roles->count() !== count($roleNames)) {
            throw ValidationException::withMessages([
                'roles' => 'Uno o más roles no están disponibles.',
            ]);
        }

        if ($roles->contains('id', $administratorRole->id) && ! in_array('permissions.manage', $this->currentPermissions($actor), true)) {
            throw ValidationException::withMessages([
                'roles' => 'Solo un Administrador puede asignar ese rol.',
            ]);
        }

        foreach ($roles as $role) {
            $this->assertActorCanGrantPermissions($actor, $role->permissions);
        }

        return $roles;
    }

    private function lockAdministratorRole(): Role
    {
        return Role::query()
            ->where('name', RoleNames::ADMINISTRATOR)
            ->where('guard_name', 'web')
            ->lockForUpdate()
            ->firstOrFail();
    }

    private function lockUser(User $target): User
    {
        return User::query()->with(['roles', 'activationApproval'])->whereNull('deleted_at')->lockForUpdate()->findOrFail($target->getKey());
    }

    private function assertActivationReviewer(User $actor, User $target): void
    {
        if (! in_array('permissions.manage', $this->currentPermissions($actor), true) || $actor->is($target)) {
            throw ValidationException::withMessages(['approval' => 'La decisión requiere otro Administrador activo autorizado.']);
        }
    }

    private function grantOrganization(User $actor, User $user, EloquentCollection $roles, int $organizationId): void
    {
        // La asociación exige que todos los roles asignados tengan alcance por organización (JJVV, jardines u otras).
        $scoped = $roles->isNotEmpty() && $roles->every(fn (Role $role): bool => $role->permissions->contains('name', PermissionCatalog::SCOPE_ORGANIZATION));
        if (! in_array('organizations.manage', $this->currentPermissions($actor), true) || ! $scoped) {
            throw ValidationException::withMessages(['organization_id' => 'Solo quien administra organizaciones puede asociarlas, y únicamente a cuentas con alcance por organización.']);
        }

        $organization = Organization::query()->with('sector:id,is_active')->lockForUpdate()->find($organizationId);
        if ($organization === null || ! $organization->is_active || ! $organization->sector?->is_active) {
            throw ValidationException::withMessages(['organization_id' => 'La organización y su territorio deben estar activos.']);
        }

        $membership = OrganizationMembership::query()->create([
            'user_id' => $user->id,
            'organization_id' => $organization->id,
            'granted_by' => $actor->id,
            'granted_at' => now(),
        ]);
        $this->activityLogger->record('organization.membership_granted', $actor, $membership, [
            'user_id' => $user->id,
            'organization_id' => $organization->id,
        ]);
    }

    private function releaseLegacyReview(User $actor, User $target): void
    {
        if (! $target->activation_review_required) {
            return;
        }

        $approval = $target->activationApproval;
        if ($approval !== null && $approval->revoked_at === null) {
            $approval->update(['revoked_at' => now()]);
        }
        $target->activation_review_required = false;
        $this->activityLogger->record('user.activation_review_released', $actor, $target, array_filter([
            'approval_id' => $approval?->id,
        ]));
    }

    private function invalidateLegacyApproval(User $actor, User $target, bool $wasAllowed): void
    {
        if (! $target->activation_review_required) {
            return;
        }

        if ($wasAllowed && $target->hasRole(RoleNames::ADMINISTRATOR, 'web')) {
            $this->assertAnotherActiveAdministratorExists($target);
        }

        $target->is_active = false;
        $approval = $target->activationApproval;
        if ($approval !== null && $approval->revoked_at === null) {
            $approval->update(['revoked_at' => now()]);
            $this->activityLogger->record('user.activation_revoked', $actor, $target, ['approval_id' => $approval->id]);
        }
    }

    private function authorizedActor(User $original, string $permission): User
    {
        $actor = User::query()->with(['roles.permissions', 'permissions', 'activationApproval'])
            ->lockForUpdate()->find($original->getKey());

        if (! $actor || (int) $original->session_generation !== (int) $actor->session_generation
            || ! $actor->canSignIn() || ! in_array($permission, $this->currentPermissions($actor), true)) {
            throw ValidationException::withMessages([
                'authorization' => 'No tienes autorización vigente para esta operación.',
            ]);
        }

        return $actor;
    }

    private function currentPermissions(User $actor): array
    {
        return $actor->roles->where('guard_name', 'web')->flatMap(fn (Role $role) => $role->permissions)
            ->concat($actor->permissions)->where('guard_name', 'web')->pluck('name')->unique()->all();
    }

    private function assertAnotherActiveAdministratorExists(User $target): void
    {
        $anotherActiveAdministrator = User::query()
            ->where('is_active', true)
            ->whereHas('roles', fn ($query) => $query
                ->where('name', RoleNames::ADMINISTRATOR)
                ->where('guard_name', 'web'))
            ->where('id', '<>', $target->getKey())
            ->with(['roles', 'activationApproval'])
            ->get()
            ->contains(fn (User $user) => $user->canSignIn());

        if (! $anotherActiveAdministrator) {
            throw ValidationException::withMessages([
                'user' => 'No se puede dejar el sistema sin un Administrador activo.',
            ]);
        }
    }
}
