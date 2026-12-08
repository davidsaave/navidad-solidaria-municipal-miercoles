<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * CR-03: reemplaza las comprobaciones fijas del rol Administrador por permisos
 * y define el alcance de las cuentas (organización o punto de entrega) como permisos
 * que cualquier rol creado desde el panel puede recibir.
 */
return new class extends Migration
{
    private const GRANTS = [
        'Administrador' => ['reports.municipal', 'toys.catalog.manage', 'organizations.manage', 'campaign_registrations.review'],
        'Encargado' => ['scope.organization'],
        'Entregador' => ['scope.delivery_point'],
    ];

    public function up(): void
    {
        DB::transaction(function (): void {
            foreach (self::GRANTS as $roleName => $names) {
                $role = DB::table('roles')->where(['name' => $roleName, 'guard_name' => 'web'])->value('id');
                foreach ($names as $name) {
                    DB::table('permissions')->insertOrIgnore(['name' => $name, 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()]);
                    if ($role !== null) {
                        $permission = DB::table('permissions')->where(['name' => $name, 'guard_name' => 'web'])->value('id');
                        DB::table('role_has_permissions')->insertOrIgnore(['role_id' => $role, 'permission_id' => $permission]);
                    }
                }
            }

            // CR-01: rol Supervisor, editable desde el panel, que puede crear cuentas de Encargado y Entregador
            // sin administrar roles. Solo se crea si la base ya tiene los roles base (no en una base recién creada).
            if (DB::table('roles')->where(['name' => 'Administrador', 'guard_name' => 'web'])->exists()) {
                DB::table('roles')->insertOrIgnore(['name' => 'Supervisor', 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()]);
                $supervisor = DB::table('roles')->where(['name' => 'Supervisor', 'guard_name' => 'web'])->value('id');
                $permissions = DB::table('permissions')->where('guard_name', 'web')->whereIn('name', self::SUPERVISOR)->pluck('id');
                foreach ($permissions as $permission) {
                    DB::table('role_has_permissions')->insertOrIgnore(['role_id' => $supervisor, 'permission_id' => $permission]);
                }
            }
        });
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** Lo necesario para crear y asociar cuentas de Encargado y Entregador (solo se conceden permisos que se poseen). */
    private const SUPERVISOR = [
        'users.view', 'users.create', 'users.update', 'organizations.manage',
        'children.view', 'children.directory.view', 'children.create', 'children.update',
        'campaigns.view', 'sectors.view', 'delivery_points.view',
        'campaign_registrations.view', 'campaign_registrations.create', 'inventory.manage',
        'deliveries.register', 'deliveries.evidence.upload',
        'deliveries.receipts.view_own', 'deliveries.evidence.download_own', 'deliveries.evidence.upload_own',
        'reports.view', 'audit.view',
    ];

    public function down(): void
    {
        $names = array_merge(...array_values(self::GRANTS));
        DB::transaction(function () use ($names): void {
            $ids = DB::table('permissions')->where('guard_name', 'web')->whereIn('name', $names)->pluck('id');
            DB::table('role_has_permissions')->whereIn('permission_id', $ids)->delete();
            DB::table('model_has_permissions')->whereIn('permission_id', $ids)->delete();
            DB::table('permissions')->whereIn('id', $ids)->delete();
        });
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
