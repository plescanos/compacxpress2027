<?php

namespace App\Support;

use Generator;
use Illuminate\Support\Str;
use League\Csv\Info;
use League\Csv\Reader;
use OpenSpout\Common\Exception\OpenSpoutException;
use OpenSpout\Reader\XLSX\Reader as LectorExcel;
use RuntimeException;

/** Lee un CSV o un Excel (.xlsx, primera hoja) cuya primera fila son los nombres de las columnas. */
final class LectorTabla
{
    public const EXTENSIONES = ['csv', 'xlsx'];

    /** @return list<string> nombres de las columnas, como los entrega leer() */
    public static function columnas(string $archivo): array
    {
        foreach (self::filas($archivo) as $celdas) {
            if (! self::vacia($celdas)) {
                return self::nombres($celdas);
            }
        }

        return [];
    }

    /** @return Generator<int, array<string, mixed>> número de fila en el archivo => columna => valor */
    public static function leer(string $archivo): Generator
    {
        $columnas = null;

        foreach (self::filas($archivo) as $numero => $celdas) {
            if (self::vacia($celdas)) {
                continue;
            }
            if ($columnas === null) {
                $columnas = self::nombres($celdas);

                continue;
            }

            $fila = [];

            foreach ($columnas as $posicion => $columna) {
                if ($columna !== '') {
                    $fila[$columna] = $celdas[$posicion] ?? null;
                }
            }

            yield $numero => $fila;
        }
    }

    /** @return Generator<int, list<mixed>> */
    private static function filas(string $archivo): Generator
    {
        // Un archivo recién subido pierde su extensión: se reconoce por su contenido.
        $inicio = (string) file_get_contents($archivo, length: 1024);

        return match (true) {
            str_starts_with($inicio, "PK\x03\x04"), Str::lower(pathinfo($archivo, PATHINFO_EXTENSION)) === 'xlsx' => self::excel($archivo),
            str_contains($inicio, "\0") => throw new RuntimeException('Solo se aceptan archivos .csv o .xlsx. Si es un .xls, ábralo en Excel y guárdelo como .xlsx.'),
            default => self::csv($archivo),
        };
    }

    /** @param  list<mixed>  $celdas */
    private static function vacia(array $celdas): bool
    {
        return array_filter($celdas, fn (mixed $celda): bool => trim((string) $celda) !== '') === [];
    }

    /**
     * @param  list<mixed>  $celdas
     * @return list<string>
     */
    private static function nombres(array $celdas): array
    {
        return array_map(fn (mixed $celda): string => Str::slug((string) $celda, '_'), $celdas);
    }

    /** @return Generator<int, list<mixed>> */
    private static function csv(string $archivo): Generator
    {
        $texto = (string) file_get_contents($archivo);

        // Excel en Windows guarda los CSV en esta codificación y con punto y coma.
        if (! mb_check_encoding($texto, 'UTF-8')) {
            $texto = mb_convert_encoding($texto, 'UTF-8', 'Windows-1252');
        }

        $lector = Reader::fromString($texto);
        $lector->setEscape('');
        $separadores = Info::getDelimiterStats($lector, [',', ';', "\t"], 5);
        arsort($separadores);
        $lector->setDelimiter((string) array_key_first($separadores));

        foreach ($lector->getRecords() as $posicion => $celdas) {
            yield $posicion + 1 => array_values($celdas);
        }
    }

    /** @return Generator<int, list<mixed>> */
    private static function excel(string $archivo): Generator
    {
        $lector = new LectorExcel;

        try {
            $lector->open($archivo);
        } catch (OpenSpoutException $error) {
            throw new RuntimeException('No se pudo abrir el Excel: el archivo está dañado o no es un .xlsx.', previous: $error);
        }

        try {
            foreach ($lector->getSheetIterator() as $hoja) {
                foreach ($hoja->getRowIterator() as $numero => $fila) {
                    yield $numero => array_map(fn (mixed $celda): mixed => is_scalar($celda) ? $celda : null, $fila->toArray());
                }

                break;
            }
        } finally {
            $lector->close();
        }
    }
}
