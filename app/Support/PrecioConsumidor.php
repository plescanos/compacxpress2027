<?php

namespace App\Support;

use App\Models\Cliente;
use App\Models\Sku;

/**
 * Precio de un SKU para el consumidor final, el que compra a un franquiciado:
 * PVP con IVA + (volumen del SKU × flete por kilo del franquiciado).
 */
final class PrecioConsumidor
{
    /** Null si falta el volumen del SKU o el flete del franquiciado. */
    public static function flete(Sku $sku, ?Cliente $franquiciado): ?float
    {
        $volumen = $sku->peso();
        $porKilo = $franquiciado?->flete_por_kilo;

        return $volumen === null || $porKilo === null ? null : round($volumen * (float) $porKilo, 3);
    }

    /** Null si falta un dato para calcularlo. */
    public static function total(Sku $sku, ?Cliente $franquiciado): ?float
    {
        $pvp = $sku->precioConIva();
        $flete = self::flete($sku, $franquiciado);

        return $pvp === null || $flete === null ? null : round($pvp + $flete, 2);
    }

    /** Lo que hay que completar para tener el precio. Null si no falta nada. */
    public static function loQueFalta(Sku $sku, ?Cliente $franquiciado): ?string
    {
        return match (true) {
            $sku->precioConIva() === null => 'Falta el PVP',
            $sku->peso() === null => 'Falta el volumen',
            $franquiciado === null => 'Falta el franquiciado',
            $franquiciado->flete_por_kilo === null => 'Falta el flete',
            default => null,
        };
    }
}
