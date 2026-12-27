<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Tarifa de IVA, guardada como palabra en `skus.iva`. El porcentaje de la tarifa general está
 * en config/skus.php: cuando el país lo cambie, se cambia ahí y no SKU por SKU.
 */
enum TarifaIva: string implements HasLabel
{
    case General = 'general';
    case Cero = 'cero';

    public function porcentaje(): float
    {
        return $this === self::General ? (float) config('skus.iva_general') : 0.0;
    }

    /** Por lo que se multiplica un precio sin IVA, o se divide uno que ya lo incluye. */
    public function factor(): float
    {
        return 1 + $this->porcentaje() / 100;
    }

    public function getLabel(): string
    {
        return $this === self::General ? "Con IVA ({$this->porcentaje()} %)" : 'IVA 0 %';
    }
}
