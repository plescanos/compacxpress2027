<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Estado del usuario, guardado como palabra en `users.status`. */
enum UserStatus: string implements HasColor, HasLabel
{
    case Activo = 'activo';
    case Inactivo = 'inactivo';

    public function getLabel(): string
    {
        return ucfirst($this->value);
    }

    public function getColor(): string
    {
        return $this === self::Activo ? 'success' : 'gray';
    }
}
