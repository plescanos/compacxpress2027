<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * A qué corresponde el precio base, guardado como palabra en `skus.precio_por`.
 * Por kilo o litro, el precio del envase es el precio base por su contenido.
 */
enum PrecioPor: string implements HasLabel
{
    case Unidad = 'unidad';
    case Kilo = 'kilo';
    case Litro = 'litro';

    public function getLabel(): string
    {
        return $this === self::Unidad ? 'Unidad (el envase completo)' : ucfirst($this->value);
    }

    public function abreviatura(): string
    {
        return match ($this) {
            self::Unidad => 'u',
            self::Kilo => 'kg',
            self::Litro => 'L',
        };
    }
}
