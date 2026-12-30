<?php

namespace App\Support;

use App\Models\ListaRentabilidad;
use App\Models\Sku;

/**
 * A cuánto compra un SKU el intermediario: PVP sin IVA − porcentaje de rentabilidad. Al facturar se le suma el IVA.
 * No incluye flete. Para el consumidor final, ver PrecioConsumidor.
 */
final class PrecioCompra
{
    /** Null si falta un dato para calcularlo. */
    public static function sinIva(Sku $sku, ?ListaRentabilidad $lista): ?float
    {
        $pvp = $sku->precioConIva();
        $porcentaje = $lista?->porcentajeDe($sku);

        return $pvp === null || $porcentaje === null ? null : round($pvp / $sku->iva->factor() * (1 - $porcentaje / 100), 2);
    }

    /** El mismo precio con el IVA que lleva la factura. */
    public static function conIva(Sku $sku, ?ListaRentabilidad $lista): ?float
    {
        $precio = self::sinIva($sku, $lista);

        return $precio === null ? null : round($precio * $sku->iva->factor(), 2);
    }

    /** Lo que hay que completar para tener el precio. Null si no falta nada. */
    public static function loQueFalta(Sku $sku, ?ListaRentabilidad $lista): ?string
    {
        return match (true) {
            $sku->precioConIva() === null => 'Falta el PVP',
            $lista?->porcentajeDe($sku) === null => 'Falta el porcentaje',
            default => null,
        };
    }
}
