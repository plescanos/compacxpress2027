<?php

namespace App\Enums;

use Filament\Support\Contracts\HasDescription;
use Filament\Support\Contracts\HasLabel;

/** De dónde sale el precio de un kit, guardado como palabra en `skus.precio_kit`. */
enum PrecioKit: string implements HasDescription, HasLabel
{
    case Suma = 'suma';
    case Propio = 'propio';

    public function getLabel(): string
    {
        return $this === self::Suma ? 'La suma de lo que contiene' : 'Un precio propio';
    }

    public function getDescription(): string
    {
        return $this === self::Suma
            ? 'Si cambia el precio de un componente, el del kit cambia solo.'
            : 'Usted lo escribe y no cambia aunque cambien los componentes.';
    }
}
