<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Tipo de usuario. Los valores coinciden con `tipo_usuario_id` del extranet antiguo
 * para que la importación sea directa.
 */
enum UserType: int implements HasLabel
{
    case Cliente = 1;
    case Colaborador = 2;
    case Administrador = 3;

    public function getLabel(): string
    {
        return match ($this) {
            self::Cliente => 'Cliente',
            self::Colaborador => 'Colaborador',
            self::Administrador => 'Administrador',
        };
    }

    /** Puede entrar al panel interno (/admin). */
    public function isStaff(): bool
    {
        return $this !== self::Cliente;
    }
}
