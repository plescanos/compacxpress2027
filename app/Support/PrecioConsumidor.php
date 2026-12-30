<?php

namespace App\Support;

use App\Models\Cliente;
use App\Models\Sku;

/**
 * Precio de un SKU para el consumidor final, el que compra a un franquiciado:
 * PVP con IVA + (volumen del SKU × flete por kilo del franquiciado × factor de flete del SKU).
 *
 * Es la fórmula del extranet antiguo (precios/controller/Precios.php): pvp_sku_base + mod_pvp × flete_por_kilo × multiplo.
 * Con factor 1 se cobra el flete normal; con 0, ninguno, y por eso no hace falta conocer el volumen ni el flete por kilo.
 */
final class PrecioConsumidor
{
    /** 0 si el SKU no paga flete. Null si falta el volumen del SKU o el flete del franquiciado. */
    public static function flete(Sku $sku, ?Cliente $franquiciado): ?float
    {
        if (! $sku->pagaFlete()) {
            return 0.0;
        }

        $volumen = $sku->peso();
        $porKilo = $franquiciado?->flete_por_kilo;

        return $volumen === null || $porKilo === null ? null : round($volumen * (float) $porKilo * (float) $sku->factor_flete, 3);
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
            ! $sku->pagaFlete() => null,
            $sku->peso() === null => 'Falta el volumen',
            $franquiciado === null => 'Falta el franquiciado',
            $franquiciado->flete_por_kilo === null => 'Falta el flete',
            default => null,
        };
    }
}
