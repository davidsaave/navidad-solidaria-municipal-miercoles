<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AdminUserManager;
use App\Support\PermissionCatalog;
use App\Support\RoleNames;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;

class RoleController extends Controller
{
    private const NAME_RULES = ['required', 'string', 'min:3', 'max:60', 'regex:/\A[\pL\pN][\pL\pN ._-]*\z/u'];

    public function index(): JsonResponse
    {
        $counts = $this->userCounts();
        $roles = Role::query()
            ->where('guard_name', 'web')
            ->with('permissions:id,name,guard_name')
            ->orderBy('id')
            ->get(['id', 'name', 'guard_name'])
            ->map(fn (Role $role): array => $this->present($role, $counts));

        return response()->json(['data' => $roles]);
    }

    /** Roles asignables con sus permisos de alcance, para el formulario de cuentas. */
    public function options(): JsonResponse
    {
        $roles = Role::query()->where('guard_name', 'web')->where('name', '<>', RoleNames::COORDINATOR)
            ->with('permissions:id,name')->orderBy('id')->get(['id', 'name'])
            ->map(fn (Role $role): array => [
                'name' => $role->name,
                'system' => in_array($role->name, RoleNames::ALL, true),
                'scopes' => $role->permissions->pluck('name')->intersect(PermissionCatalog::SCOPES)->values(),
                'permissions_count' => $role->permissions->count(),
            ]);

        return response()->json(['data' => $roles]);
    }

    public function store(Request $request, AdminUserManager $userManager): JsonResponse
    {
        $data = $request->validate([
            'name' => [...self::NAME_RULES, Rule::unique('roles', 'name')->where('guard_name', 'web')],
            'permissions' => ['present', 'array', 'max:100'],
            'permissions.*' => ['required', 'string', 'distinct', Rule::in(PermissionCatalog::ALL)],
        ], $this->messages());

        $role = $userManager->createRole($request->user(), trim($data['name']), $data['permissions']);

        return response()->json(['data' => $this->present($role, $this->userCounts())], JsonResponse::HTTP_CREATED);
    }

    public function update(Request $request, Role $role, AdminUserManager $userManager): JsonResponse
    {
        abort_unless($role->guard_name === 'web', 404);
        $data = $request->validate([
            'name' => [...self::NAME_RULES, Rule::unique('roles', 'name')->where('guard_name', 'web')->ignore($role->id)],
        ], $this->messages());

        $role = $userManager->renameRole($request->user(), $role, trim($data['name']));

        return response()->json(['data' => $this->present($role, $this->userCounts())]);
    }

    public function destroy(Request $request, Role $role, AdminUserManager $userManager): JsonResponse
    {
        abort_unless($role->guard_name === 'web', 404);
        $userManager->deleteRole($request->user(), $role);

        return response()->json(null, JsonResponse::HTTP_NO_CONTENT);
    }

    public function syncPermissions(Request $request, Role $role, AdminUserManager $userManager): JsonResponse
    {
        abort_unless($role->guard_name === 'web', 404);

        $data = $request->validate([
            'permissions' => ['present', 'array', 'max:100'],
            'permissions.*' => ['required', 'string', 'distinct', Rule::in(PermissionCatalog::ALL)],
        ]);

        $role = $userManager->syncRolePermissions($request->user(), $role, $data['permissions']);

        return response()->json(['data' => $this->present($role, $this->userCounts())]);
    }

    /** Cuentas vigentes por rol (sin las retiradas). */
    private function userCounts(): array
    {
        return DB::table(config('permission.table_names.model_has_roles').' as assigned')
            ->join('users', 'users.id', '=', 'assigned.model_id')
            ->where('assigned.model_type', (new User)->getMorphClass())
            ->whereNull('users.deleted_at')
            ->groupBy('assigned.role_id')
            ->selectRaw('assigned.role_id, count(*) as total')
            ->pluck('total', 'role_id')
            ->map(fn ($total): int => (int) $total)
            ->all();
    }

    private function present(Role $role, array $counts): array
    {
        return [
            'id' => $role->id,
            'name' => $role->name,
            'permissions' => $role->permissions->pluck('name')->values(),
            'ineffective_permissions' => PermissionCatalog::ineffectiveFor($role->permissions->pluck('name')->all()),
            'users_count' => $counts[$role->id] ?? 0,
            // Los roles base sostienen reglas de negocio (punto de entrega, organización); no se renombran ni eliminan.
            'system' => in_array($role->name, RoleNames::ALL, true),
            'protected' => $role->name === RoleNames::ADMINISTRATOR,
            'assignable' => $role->name !== RoleNames::COORDINATOR,
        ];
    }

    private function messages(): array
    {
        return [
            'name.required' => 'El nombre del rol es obligatorio.',
            'name.min' => 'El nombre del rol debe tener al menos 3 caracteres.',
            'name.max' => 'El nombre del rol admite hasta 60 caracteres.',
            'name.regex' => 'El nombre del rol solo admite letras, números, espacios, puntos, guiones y guiones bajos.',
            'name.unique' => 'Ya existe un rol con ese nombre.',
        ];
    }
}
