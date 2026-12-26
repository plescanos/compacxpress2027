<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Support\Access;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Crea los permisos y roles que falten. Se puede repetir sin perder lo editado en /admin/roles:
 * a un rol existente solo se le agregan los permisos recién incorporados al catálogo.
 */
class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $permisosNuevos = [];

        foreach (array_keys(Access::PERMISSIONS) as $name) {
            if (Permission::findOrCreate($name, 'web')->wasRecentlyCreated) {
                $permisosNuevos[] = $name;
            }
        }

        foreach (array_keys(Access::ROLES) as $roleName) {
            $role = Role::findOrCreate($roleName, 'web');
            $iniciales = Access::permisosIniciales($roleName);

            $role->givePermissionTo(
                $role->wasRecentlyCreated ? $iniciales : array_values(array_intersect($iniciales, $permisosNuevos))
            );
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
