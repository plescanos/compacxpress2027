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

    /** @return Generator<int, array<string, mixed>> número de fila en el archivo => columna => valor */
    public static function leer(string $archivo): Generator
    {
        $columnas = null;
        $filas = match (Str::lower(pathinfo($archivo, PATHINFO_EXTENSION))) {
            'csv' => self::csv($archivo),
            'xlsx' => self::excel($archivo),
            default => throw new RuntimeException('Solo se aceptan archivos .csv o .xlsx. Si es un .xls, guárdelo como .xlsx.'),
        };

        foreach ($filas as $numero => $celdas) {
            if (array_filter($celdas, fn (mixed $celda): bool => trim((string) $celda) !== '') === []) {
                continue;
            }
            if ($columnas === null) {
                $columnas = array_map(fn (mixed $celda): string => Str::slug((string) $celda, '_'), $celdas);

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
            throw new RuntimeException("No se pudo abrir {$archivo}: no parece un Excel .xlsx.", previous: $error);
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
