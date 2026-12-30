<?php

namespace App\Support;

use App\Models\Cliente;
use App\Models\Sku;

/**
 * Precio de un SKU para el consumidor final, el que compra a un cliente de Compac (por ejemplo, un franquiciado):
 * PVP con IVA + (volumen del SKU × flete por kilo del cliente × factor de flete).
 *
 * Es la fórmula del extranet antiguo (precios/controller/Precios.php): pvp_sku_base + mod_pvp × flete_por_kilo × multiplo.
 * El factor es el del cliente, el de su lista o el del SKU, en ese orden (ver Cliente::factorFlete()).
 * Con factor 1 se cobra el flete normal; con 0, ninguno, y por eso no hace falta conocer el volumen ni el flete por kilo.
 */
final class PrecioConsumidor
{
    /** 0 si el SKU no paga flete. Null si falta el volumen del SKU o el flete del cliente. */
    public static function flete(Sku $sku, Cliente $cliente): ?float
    {
        $factor = $cliente->factorFlete($sku);

        if ($factor <= 0.0) {
            return 0.0;
        }

        $volumen = $sku->peso();
        $porKilo = $cliente->flete_por_kilo;

        return $volumen === null || $porKilo === null ? null : round($volumen * (float) $porKilo * $factor, 3);
    }

    /** Null si falta un dato para calcularlo. */
    public static function total(Sku $sku, Cliente $cliente): ?float
    {
        $pvp = $sku->precioConIva();
        $flete = self::flete($sku, $cliente);

        return $pvp === null || $flete === null ? null : round($pvp + $flete, 2);
    }

    /** Lo que hay que completar para tener el precio. Null si no falta nada. */
    public static function loQueFalta(Sku $sku, Cliente $cliente): ?string
    {
        return match (true) {
            $sku->precioConIva() === null => 'Falta el PVP',
            $cliente->factorFlete($sku) <= 0.0 => null,
            $sku->peso() === null => 'Falta el volumen',
            $cliente->flete_por_kilo === null => 'Falta el flete',
            default => null,
        };
    }
}
