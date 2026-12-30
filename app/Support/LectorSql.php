<?php

namespace App\Support;

use Generator;
use Illuminate\Support\Str;

/**
 * Lee las filas de los INSERT de un archivo .sql, como los exporta Sequel Ace o phpMyAdmin.
 * Solo lee el texto: nunca ejecuta el SQL.
 */
final class LectorSql
{
    /** Un valor: texto entre comillas simples, con sus escapes, o lo que haya hasta la coma (número o NULL). */
    private const VALOR = "'(?:[^'\\\\]|\\\\.|'')*+'|[^\s',()][^',()]*+";

    public static function reconoce(string $texto): bool
    {
        return preg_match('/^\s*INSERT\s+INTO\s/im', $texto) === 1;
    }

    /** @return Generator<int, array<string, ?string>> número de fila, contando solo las de datos => columna => valor */
    public static function leer(string $texto): Generator
    {
        $numero = 0;
        $posicion = 0;

        // Cada INSERT dice sus columnas; un archivo grande trae varios.
        while (preg_match('/INSERT\s+INTO\s+[^\s(]+\s*\(([^)]*)\)\s*VALUES\s*/i', $texto, $insert, PREG_OFFSET_CAPTURE, $posicion) === 1) {
            $columnas = array_map(fn (string $columna): string => Str::slug($columna, '_'), explode(',', $insert[1][0]));
            $posicion = $insert[0][1] + strlen($insert[0][0]);

            while (preg_match('/\G\s*,?\s*\(((?:'.self::VALOR.'|[\s,])*+)\)/s', $texto, $fila, 0, $posicion) === 1) {
                $posicion += strlen($fila[0]);
                preg_match_all('/'.self::VALOR.'/s', $fila[1], $valores);
                $valores = array_map(self::valor(...), $valores[0]);

                if (count($valores) === count($columnas)) {
                    yield ++$numero => array_combine($columnas, $valores);
                }
            }
        }
    }

    private static function valor(string $valor): ?string
    {
        $valor = trim($valor);

        if (Str::upper($valor) === 'NULL') {
            return null;
        }

        return str_starts_with($valor, "'") ? stripslashes(str_replace("''", "'", substr($valor, 1, -1))) : $valor;
    }
}
