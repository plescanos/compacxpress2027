<?php

namespace App\Support;

use App\Enums\PrecioPor;
use Illuminate\Support\Str;

/**
 * Peso que corresponde a un SKU según su contenido, con la regla de la fábrica: 1 litro = 1 kilo,
 * salvo el alcohol. Es solo una propuesta: un peso ya escrito o importado siempre manda.
 */
final class PesoSku
{
    /** Litros o kilos de cada unidad que se reconoce en la presentación. */
    private const LITROS = ['galon' => 3.785, 'litro' => 1.0, 'ml' => 0.001];

    private const KILOS = ['kilo' => 1.0, 'gramo' => 0.001];

    private const UNIDADES = [
        'galon' => 'galones|galon|gal',
        'litro' => 'litros|litro|lts|lt|l',
        'ml' => 'mililitros|mililitro|ml|cc',
        'kilo' => 'kilogramos|kilogramo|kilos|kilo|kgs|kg',
        'gramo' => 'gramos|gramo|grs|gr|g',
    ];

    /**
     * El contenido a granel, si lo hay, o lo que diga la presentación ("Galón", "Caneca 20 L", "Caja 12 x 500 ml").
     * Null si no se puede saber, por ejemplo con "Caja x 12" o con litros de alcohol.
     */
    public static function proponer(?string $nombre, ?string $presentacion, PrecioPor $precioPor = PrecioPor::Unidad, ?float $contenido = null): ?float
    {
        [$cantidad, $enLitros] = self::cantidad($presentacion, $precioPor, $contenido);

        return $cantidad === null || ($enLitros && self::esAlcohol($nombre, $presentacion)) ? null : $cantidad;
    }

    /** Tiene litros conocidos, pero es alcohol: la regla no sirve y hay que escribir el peso. */
    public static function faltaPorAlcohol(?string $nombre, ?string $presentacion, PrecioPor $precioPor = PrecioPor::Unidad, ?float $contenido = null): bool
    {
        [$cantidad, $enLitros] = self::cantidad($presentacion, $precioPor, $contenido);

        return $cantidad !== null && $enLitros && self::esAlcohol($nombre, $presentacion);
    }

    private static function esAlcohol(?string $nombre, ?string $presentacion): bool
    {
        return str_contains(self::limpiar("{$nombre} {$presentacion}"), 'alcohol');
    }

    /** @return array{0: ?float, 1: bool} cantidad y si está en litros (si no, en kilos) */
    private static function cantidad(?string $presentacion, PrecioPor $precioPor, ?float $contenido): array
    {
        if ($precioPor !== PrecioPor::Unidad) {
            return [$contenido > 0 ? round($contenido, 3) : null, $precioPor === PrecioPor::Litro];
        }

        $texto = str_replace(',', '.', self::limpiar((string) $presentacion));
        $numero = '(?:(?<entero>\d+)\s+)?(?<arriba>\d+)\/(?<abajo>[1-9]\d*)|(?<decimal>\d+(?:\.\d+)?)|(?<medio>medio|media)';
        $grupos = collect(self::UNIDADES)->map(fn (string $nombres, string $unidad): string => "(?<{$unidad}>{$nombres})")->join('|');

        if (preg_match("/(?:(?<veces>\d+)\s*x\s*)?(?<![\d.\/])(?:{$numero})\s*(?:{$grupos})(?![a-z])/", $texto, $partes, PREG_UNMATCHED_AS_NULL)) {
            $valor = match (true) {
                $partes['medio'] !== null => 0.5,
                $partes['decimal'] !== null => (float) $partes['decimal'],
                default => (int) $partes['entero'] + (int) $partes['arriba'] / (int) $partes['abajo'],
            };
            $valor *= (int) ($partes['veces'] ?? 1);
        } elseif (preg_match('/(?<![a-z])(?:(?<galon>galon)|(?<litro>litro)|(?<kilo>kilo))(?![a-z])/', $texto, $partes, PREG_UNMATCHED_AS_NULL) && ! preg_match('/\d/', $texto)) {
            $valor = 1.0;
        } else {
            return [null, false];
        }

        foreach (self::LITROS + self::KILOS as $unidad => $factor) {
            if (($partes[$unidad] ?? null) !== null) {
                $total = round($valor * $factor, 3);

                return [$total > 0 ? $total : null, isset(self::LITROS[$unidad])];
            }
        }

        return [null, false];
    }

    private static function limpiar(string $texto): string
    {
        return Str::lower(Str::ascii(Str::squish($texto)));
    }
}
