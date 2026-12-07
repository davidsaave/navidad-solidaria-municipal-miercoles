<?php

namespace Database\Seeders;

use App\Support\PermissionCatalog;
use App\Support\RoleNames;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        DB::transaction(function (): void {
            $administrator = Role::findOrCreate(RoleNames::ADMINISTRATOR, 'web');
            Role::query()->lockForUpdate()->findOrFail($administrator->id);

            $permissions = collect(PermissionCatalog::ALL)
                ->mapWithKeys(fn (string $name): array => [
                    $name => Permission::findOrCreate($name, 'web'),
                ]);

            foreach (PermissionCatalog::ROLE_PERMISSIONS as $roleName => $permissionNames) {
                $role = Role::findOrCreate($roleName, 'web');
                $role->syncPermissions($permissions->only($permissionNames)->values());
            }

            foreach (RoleNames::ALL as $roleName) {
                Role::findOrCreate($roleName, 'web');
            }
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
