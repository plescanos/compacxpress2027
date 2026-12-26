<?php

namespace App\Models;

use App\Support\Access;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use LogicException;
use Spatie\Permission\Models\Role as SpatieRole;

/**
 * Rol con nombre visible (`etiqueta`) y descripción.
 * `name` es el nombre interno (p. ej. jefe_comercial): lo usan el código y la importación, y no cambia.
 *
 * @property ?string $etiqueta
 * @property ?string $descripcion
 * @property ?int $creado_por
 * @property-read ?User $creador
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

    /** Usuario que creó el rol en /admin/roles. */
    public function creador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creado_por');
    }

    /** "Default" si viene con el programa, el nombre de quien lo creó, o "Sin registro" si no se guardó ese dato. */
    public function nombreCreador(): string
    {
        return $this->isSystem() ? 'Default' : ($this->creador->name ?? 'Sin registro');
    }

    protected static function booted(): void
    {
        static::creating(function (Role $role): void {
            $info = Access::ROLE_INFO[$role->name] ?? null;

            $role->etiqueta ??= $info['etiqueta'] ?? Str::headline($role->name);
            $role->descripcion ??= $info['descripcion'] ?? null;
            $role->creado_por ??= Auth::id();
        });

        // Último seguro, además de RolePolicy: ningún proceso puede borrar un rol del sistema.
        static::deleting(function (Role $role): void {
            throw_if($role->isSystem(), LogicException::class, "El rol {$role->name} viene con el programa y no se puede borrar.");
        });
    }
}
