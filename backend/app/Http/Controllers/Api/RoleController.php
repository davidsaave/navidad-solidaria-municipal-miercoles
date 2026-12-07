<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AdminUserManager;
use App\Support\PermissionCatalog;
use App\Support\RoleNames;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;

class RoleController extends Controller
{
    public function index()
    {
        $roles = Role::query()
            ->where('guard_name', 'web')
            ->whereIn('name', RoleNames::ALL)
            ->with('permissions:id,name,guard_name')
            ->orderBy('id')
            ->get(['id', 'name', 'guard_name'])
            ->map(fn (Role $role): array => [
                'id' => $role->id,
                'name' => $role->name,
                'permissions' => $role->permissions->pluck('name')->values(),
                'protected' => $role->name === RoleNames::ADMINISTRATOR,
            ]);

        return response()->json(['data' => $roles]);
    }

    public function syncPermissions(Request $request, Role $role, AdminUserManager $userManager)
    {
        abort_unless($role->guard_name === 'web' && in_array($role->name, RoleNames::ALL, true), 404);

        $data = $request->validate([
            'permissions' => ['present', 'array', 'max:100'],
            'permissions.*' => ['required', 'string', Rule::in(PermissionCatalog::ALL)],
        ]);

        return $userManager->syncRolePermissions($request->user(), $role, $data['permissions']);
    }
}
