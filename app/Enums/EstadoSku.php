<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Guardado como palabra en `skus.estado`. */
enum EstadoSku: string implements HasColor, HasLabel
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
