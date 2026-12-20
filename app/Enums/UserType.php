<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Tipo de usuario, guardado como palabra en `users.tipo_usuario`
 * (igual que la columna `tipo_usuario` VARCHAR de la base actual).
 */
enum UserType: string implements HasLabel
{
    case Cliente = 'cliente';
    case Colaborador = 'colaborador';
    case Administrador = 'administrador';

    public function getLabel(): string
    {
        return ucfirst($this->value);
    }

    /** Puede entrar al panel interno (/admin). */
    public function isStaff(): bool
    {
        return $this !== self::Cliente;
    }
}
