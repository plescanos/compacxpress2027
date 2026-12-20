<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Tipo de usuario, guardado como palabra en `users.tipo_usuario`
 * con los mismos valores que la columna `tipo_usuario` de la base actual.
 */
enum UserType: string implements HasLabel
{
    case Cliente = 'cliente';
    case Empresa = 'empresa';
    case Superusuario = 'superusuario';

    public function getLabel(): string
    {
        return match ($this) {
            self::Cliente => 'Cliente',
            self::Empresa => 'Empresa (colaborador)',
            self::Superusuario => 'Superusuario',
        };
    }

    /** Puede entrar al panel interno (/admin). */
    public function isStaff(): bool
    {
        return $this !== self::Cliente;
    }
}
