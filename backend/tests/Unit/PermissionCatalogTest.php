<?php

namespace Tests\Unit;

use App\Support\PermissionCatalog;
use App\Support\RoleNames;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PermissionCatalogTest extends TestCase
{
    public function test_every_role_has_only_known_permissions(): void
    {
        $this->assertSame(RoleNames::ALL, array_keys(PermissionCatalog::ROLE_PERMISSIONS));

        foreach (PermissionCatalog::ROLE_PERMISSIONS as $permissions) {
            $this->assertSame([], array_diff($permissions, PermissionCatalog::ALL));
        }
    }

    #[DataProvider('administrativePermissions')]
    public function test_only_administrator_has_user_administration_permissions(string $permission): void
    {
        $this->assertContains($permission, PermissionCatalog::ROLE_PERMISSIONS[RoleNames::ADMINISTRATOR]);
        $this->assertNotContains($permission, PermissionCatalog::ROLE_PERMISSIONS[RoleNames::COORDINATOR]);
        $this->assertNotContains($permission, PermissionCatalog::ROLE_PERMISSIONS[RoleNames::MANAGER]);
        $this->assertNotContains($permission, PermissionCatalog::ROLE_PERMISSIONS[RoleNames::DELIVERER]);
    }

    public static function administrativePermissions(): array
    {
        return [
            'create users' => ['users.create'],
            'update users' => ['users.update'],
            'deactivate users' => ['users.deactivate'],
            'assign roles' => ['users.assign_roles'],
            'manage permissions' => ['permissions.manage'],
        ];
    }
}
