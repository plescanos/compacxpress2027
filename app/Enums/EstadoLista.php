<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Guardado como palabra en `listas_productos.estado`. */
enum EstadoLista: string implements HasColor, HasLabel
{
    case Activa = 'activa';
    case Inactiva = 'inactiva';

    public function getLabel(): string
    {
        return ucfirst($this->value);
    }

    public function getColor(): string
    {
        return $this === self::Activa ? 'success' : 'gray';
    }
}
