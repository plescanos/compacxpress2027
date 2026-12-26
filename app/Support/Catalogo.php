<?php

namespace App\Support;

use App\Models\Sku;
use Illuminate\Support\Str;

/**
 * Categoría, presentación, marca y grupo de los SKU: texto, sin tablas aparte. Las opciones son las que
 * ya se usan, y "QUIMICOS", "químicos" y "Químicos" cuentan como la misma (se conserva la primera escrita).
 */
final class Catalogo
{
    public const COLUMNAS = ['categoria', 'presentacion', 'marca', 'grupo'];

    /** @return array<string, string> texto => texto */
    public static function opciones(string $columna): array
    {
        abort_unless(in_array($columna, self::COLUMNAS, true), 500);

        $usadas = Sku::query()->whereNotNull($columna)->distinct()->orderBy($columna)->pluck($columna);

        return $usadas->combine($usadas)->all();
    }

    /** El texto ya registrado que equivale al escrito o, si no hay, el escrito sin espacios de más. */
    public static function normalizar(string $columna, ?string $texto): ?string
    {
        $texto = Str::squish((string) $texto);

        if ($texto === '') {
            return null;
        }

        return collect(self::opciones($columna))
            ->first(fn (string $usada): bool => self::clave($usada) === self::clave($texto)) ?? $texto;
    }

    /** @return array<string, string> las que contienen lo escrito y, si no existe igual, la opción de agregarla */
    public static function buscar(string $columna, string $texto): array
    {
        $clave = self::clave($texto);
        $encontradas = array_filter(self::opciones($columna), fn (string $usada): bool => str_contains(self::clave($usada), $clave));
        $normalizada = self::normalizar($columna, $texto);

        return $normalizada === null || mb_strlen($normalizada) > 100 || isset($encontradas[$normalizada])
            ? $encontradas
            : $encontradas + [$normalizada => "Agregar \"{$normalizada}\""];
    }

    /** Sin tildes, mayúsculas ni espacios repetidos; conserva signos, porque "1.5 L" y "15 L" no son lo mismo. */
    private static function clave(string $texto): string
    {
        return Str::lower(Str::ascii(Str::squish($texto)));
    }
}
