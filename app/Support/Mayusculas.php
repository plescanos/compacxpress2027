<?php

namespace App\Support;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/** El nombre de los SKU se guarda en mayúsculas, menos las unidades de medida, que quedan como se escribieron. */
final class Mayusculas
{
    /** "g" y "l" son unidades solo después de un número. */
    private const UNIDADES = '(?<!\p{L})(?:ml|cc|mg|grs?|kgs?|lts?|ltrs?|oz|cm|mm)(?!\p{L})|(?<=\d|\d\s)[gl](?!\p{L})';

    /** "limón 500 ml" → "LIMÓN 500 ml". */
    public static function texto(?string $texto): ?string
    {
        // Un texto dañado se deja igual hasta repararlo: cambiar sus símbolos impediría saber qué letra eran.
        if ($texto === null || TextoDanado::reparar($texto) !== $texto || TextoDanado::tienePerdidas($texto)) {
            return $texto;
        }

        return preg_replace_callback(
            '/(?:'.self::UNIDADES.')(*SKIP)(*FAIL)|\p{L}/iu',
            fn (array $partes): string => Str::upper($partes[0]),
            $texto,
        ) ?? $texto;
    }

    /** Búsqueda en una columna guardada en mayúsculas. SQLite no reconoce "ó" y "Ó" como la misma letra. */
    public static function buscar(string $columna): Closure
    {
        return fn (Builder $query, string $search): Builder => $query->whereLike($columna, '%'.Str::upper($search).'%');
    }
}
