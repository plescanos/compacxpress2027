<?php

namespace App\Support;

use App\Enums\PrecioPor;
use App\Models\Presentacion;
use Illuminate\Support\Str;

/**
 * Peso que corresponde a un SKU según su contenido, con la regla de la fábrica para órdenes y flete: 1 litro = 1 kilo
 * en todos los líquidos, también el alcohol. Es solo una propuesta: un peso ya escrito o importado siempre manda.
 */
final class PesoSku
{
    /** Kilos de cada unidad que se reconoce en la presentación. */
    private const KILOS = ['galon' => 3.785, 'litro' => 1.0, 'ml' => 0.001, 'kilo' => 1.0, 'gramo' => 0.001];

    private const UNIDADES = [
        'galon' => 'galones|galon|gal',
        'litro' => 'litros|litro|lts|lt|l',
        'ml' => 'mililitros|mililitro|ml|cc',
        'kilo' => 'kilogramos|kilogramo|kilos|kilo|kgs|kg',
        'gramo' => 'gramos|gramo|grs|gr|g',
    ];

    /**
     * El contenido a granel, si lo hay, o el de la presentación, sea ya registrada (su slug) o recién escrita.
     * Null si no se puede saber, por ejemplo con "Caja x 12".
     */
    public static function proponer(?string $presentacion, PrecioPor $precioPor = PrecioPor::Unidad, ?float $contenido = null): ?float
    {
        if ($precioPor !== PrecioPor::Unidad && $contenido > 0) {
            return round($contenido, 3);
        }

        return $presentacion === null ? null : self::contenido($presentacion);
    }

    /** Kilos o litros que trae una presentación, sea ya registrada (su slug) o recién escrita. */
    public static function contenido(string $presentacion): ?float
    {
        $registrada = Presentacion::query()->where('slug', $presentacion)->first();

        if ($registrada === null) {
            return self::desdeTexto($presentacion);
        }

        return $registrada->contenido === null ? null : (float) $registrada->contenido;
    }

    /** Lee un tamaño en un texto: "Galón", "Caneca 20 L", "Caja 12 x 500 ml". */
    public static function desdeTexto(?string $texto): ?float
    {
        $texto = str_replace(',', '.', self::limpiar((string) $texto));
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
            return null;
        }

        foreach (self::KILOS as $unidad => $factor) {
            if (($partes[$unidad] ?? null) !== null) {
                $total = round($valor * $factor, 3);

                return $total > 0 ? $total : null;
            }
        }

        return null;
    }

    private static function limpiar(string $texto): string
    {
        return Str::lower(Str::ascii(Str::squish($texto)));
    }
}
