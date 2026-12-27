<?php

namespace App\Support;

use App\Enums\PrecioPor;
use App\Models\Presentacion;
use Illuminate\Support\Str;

/**
 * Peso que corresponde a un SKU según su contenido, con la regla de la fábrica para órdenes y flete: 1 litro = 1 kilo
 * en todos los líquidos, también el alcohol. De un galón para abajo, el volumen es siempre 1. Es solo una propuesta: un peso ya escrito o importado siempre manda.
 */
final class PesoSku
{
    /** Kilos de cada unidad que se reconoce en la presentación. */
    private const KILOS = ['galon' => 3.785, 'litro' => 1.0, 'ml' => 0.001, 'kilo' => 1.0, 'gramo' => 0.001];

    /** Hasta estos kilos (un galón), el flete se cobra con volumen 1. */
    public const HASTA_UN_GALON = 3.785;

    public const MINIMO = 1.0;

    private const UNIDADES = [
        'galon' => 'galones|galon|gal',
        'litro' => 'litros|litro|lts|lt|l',
        'ml' => 'mililitros|mililitro|ml|cc',
        'kilo' => 'kilogramos|kilogramo|kilos|kilo|kgs|kg',
        'gramo' => 'gramos|gramo|grs|gr|g',
    ];

    /** Número por el que se multiplica el flete por kilo: 1 hasta un galón y los kilos reales de ahí en adelante. Null si no se conoce. */
    public static function volumen(?float $kilos): ?float
    {
        return $kilos !== null && $kilos <= self::HASTA_UN_GALON ? self::MINIMO : $kilos;
    }

    /**
     * El contenido a granel, si lo hay, o el de la presentación, sea ya registrada (su slug) o recién escrita.
     * Null si no se puede saber, por ejemplo con "Caja x 12".
     */
    public static function proponer(?string $presentacion, PrecioPor $precioPor = PrecioPor::Unidad, ?float $contenido = null): ?float
    {
        if ($precioPor !== PrecioPor::Unidad && $contenido > 0) {
            return self::volumen(round($contenido, 3));
        }

        return self::volumen($presentacion === null ? null : self::contenido($presentacion));
    }

    /**
     * Kilos o litros que trae una presentación, sea ya registrada (su slug) o recién escrita. Con ellos se calcula el
     * precio a granel, así que no aplica la regla del flete: "1 Galón" son 3.785 aunque su volumen sea 1.
     */
    public static function contenido(string $presentacion): ?float
    {
        $registrada = Presentacion::query()->where('slug', $presentacion)->first();

        if ($registrada === null) {
            return self::desdeTexto($presentacion);
        }

        $volumen = $registrada->contenido === null ? null : (float) $registrada->contenido;

        return $volumen === self::MINIMO ? self::desdeTexto($registrada->nombre) ?? $volumen : $volumen;
    }

    /** Lee un tamaño en un texto: "Galón", "Caneca 20 L", "Caja 12 x 500 ml". */
    public static function desdeTexto(?string $texto): ?float
    {
        return self::leer($texto)[0] ?? null;
    }

    /** Unidad en la que está escrito el tamaño: galon, litro, ml, kilo o gramo. */
    public static function unidad(?string $texto): ?string
    {
        return self::leer($texto)[1] ?? null;
    }

    public static function esLiquido(?string $texto): bool
    {
        return in_array(self::unidad($texto), ['galon', 'litro', 'ml'], true);
    }

    /** @return ?array{0: float, 1: string} kilos y unidad */
    private static function leer(?string $texto): ?array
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

                return $total > 0 ? [$total, $unidad] : null;
            }
        }

        return null;
    }

    private static function limpiar(string $texto): string
    {
        return Str::lower(Str::ascii(Str::squish($texto)));
    }
}
