<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permiso para cargar SKU en bloque. En una base ya en uso lo reciben los roles que gestionan SKU;
 * en una nueva lo crea RolesAndPermissionsSeeder.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $gestionar = Permission::query()->where(['name' => 'productos.gestionar', 'guard_name' => 'web'])->first();

        if ($gestionar === null) {
            return;
        }

        $cargar = Permission::findOrCreate('productos.cargar', 'web');
        $gestionar->roles->each(fn ($rol) => $rol->givePermissionTo($cargar));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::query()->where(['name' => 'productos.cargar', 'guard_name' => 'web'])->first()?->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
