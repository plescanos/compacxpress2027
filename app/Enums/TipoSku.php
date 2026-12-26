<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasDescription;
use Filament\Support\Contracts\HasLabel;

/** Guardado como palabra en `skus.tipo`. */
enum TipoSku: string implements HasColor, HasDescription, HasLabel
{
    case Simple = 'simple';
    case Kit = 'kit';

    public function getLabel(): string
    {
        return $this === self::Simple ? 'Producto' : 'Kit';
    }

    public function getDescription(): string
    {
        return $this === self::Simple
            ? 'Un solo artículo, con su propio precio y peso.'
            : 'Varios SKU que se venden juntos con un solo código.';
    }

    public function getColor(): string
    {
        return $this === self::Simple ? 'gray' : 'primary';
    }
}
