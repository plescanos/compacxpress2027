<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permisos de listas de precios. En una base ya en uso las ven los roles que ven clientes y las gestionan
 * los que gestionan SKU; en una nueva los crea RolesAndPermissionsSeeder.
 */
return new class extends Migration
{
    private const COMO = ['listas.ver' => ['clientes.ver', 'productos.gestionar'], 'listas.gestionar' => ['productos.gestionar']];

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::COMO as $nuevo => $existentes) {
            $roles = Permission::query()->whereIn('name', $existentes)->where('guard_name', 'web')->with('roles')->get()->flatMap->roles;

            if ($roles->isNotEmpty()) {
                $permiso = Permission::findOrCreate($nuevo, 'web');
                $roles->unique('id')->each(fn ($rol) => $rol->givePermissionTo($permiso));
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::query()->whereIn('name', array_keys(self::COMO))->where('guard_name', 'web')->get()->each->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
