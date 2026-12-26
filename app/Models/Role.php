<?php

namespace App\Models;

use App\Support\Access;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role as SpatieRole;

/**
 * Rol con nombre visible (`etiqueta`) y descripción.
 * `name` es el nombre interno (p. ej. jefe_comercial): lo usan el código y la importación, y no cambia.
 *
 * @property ?string $etiqueta
 * @property ?string $descripcion
 */
class Role extends SpatieRole
{
    public static function nombreInterno(string $etiqueta): string
    {
        return Str::slug($etiqueta, '_');
    }

    /** Los roles del sistema se pueden editar, pero no borrar. */
    public function isSystem(): bool
    {
        return array_key_exists($this->name, Access::ROLES);
    }

    protected static function booted(): void
    {
        static::creating(function (Role $role): void {
            $info = Access::ROLE_INFO[$role->name] ?? null;

            $role->etiqueta ??= $info['etiqueta'] ?? Str::headline($role->name);
            $role->descripcion ??= $info['descripcion'] ?? null;
        });
    }
}
