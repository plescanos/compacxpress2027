<?php

use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permisos para respaldar y actualizar la base de clientes. En una base ya en uso empiezan solo en Gerente e IT;
 * a los demás se les da en /admin/roles. En una nueva los crea RolesAndPermissionsSeeder.
 */
return new class extends Migration
{
    private const PERMISOS = ['usuarios.respaldar_clientes', 'usuarios.actualizar_clientes'];

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $roles = Role::query()->whereIn('name', ['gerente', 'it'])->where('guard_name', 'web')->get();

        if ($roles->isNotEmpty()) {
            $permisos = array_map(fn (string $permiso) => Permission::findOrCreate($permiso, 'web'), self::PERMISOS);
            $roles->each(fn (Role $rol) => $rol->givePermissionTo($permisos));
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::query()->whereIn('name', self::PERMISOS)->where('guard_name', 'web')->get()->each->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
