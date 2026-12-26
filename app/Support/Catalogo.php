<?php

namespace App\Support;

use App\Models\Categoria;
use App\Models\Presentacion;
use App\Models\Sku;
use Illuminate\Support\Str;

/**
 * Categoría, presentación, marca y grupo de los SKU, guardados con palabras y no con ids.
 *
 * - Categoría y presentación tienen tabla, porque llevan orden, color o contenido. El SKU guarda su slug ("limpieza_hogar").
 * - Marca y grupo son solo texto: sus opciones son las que ya se usan.
 *
 * En todas, "QUIMICOS", "químicos" y "Químicos" cuentan como la misma.
 */
final class Catalogo
{
    public const COLUMNAS = ['categoria', 'presentacion', 'marca', 'grupo'];

    /** @var array<string, class-string<Categoria|Presentacion>> */
    private const CON_TABLA = ['categoria' => Categoria::class, 'presentacion' => Presentacion::class];

    /** "Lavandería" → "lavanderia". El punto decimal cuenta, porque "1.5 L" y "15 L" no son lo mismo. */
    public static function slug(string $texto): string
    {
        return Str::slug(preg_replace('/(?<=\d)[.,\/](?=\d)/', ' ', $texto), '_');
    }

    /** @return array<string, string> valor que se guarda => nombre para mostrar */
    public static function opciones(string $columna): array
    {
        abort_unless(in_array($columna, self::COLUMNAS, true), 500);

        if (isset(self::CON_TABLA[$columna])) {
            return self::CON_TABLA[$columna]::query()->orderBy('orden')->orderBy('nombre')->pluck('nombre', 'slug')->all();
        }

        $usadas = Sku::query()->whereNotNull($columna)->distinct()->orderBy($columna)->pluck($columna);

        return $usadas->combine($usadas)->all();
    }

    /** Nombre para mostrar de un valor guardado o, si es nuevo, el texto tal cual. */
    public static function nombre(string $columna, ?string $valor): ?string
    {
        return $valor === null ? null : (string) (self::opciones($columna)[$valor] ?? $valor);
    }

    /** El valor ya registrado que equivale al texto o, si no hay, el texto sin espacios de más. */
    public static function normalizar(string $columna, ?string $texto): ?string
    {
        $texto = Str::squish((string) $texto);

        if ($texto === '') {
            return null;
        }

        foreach (self::opciones($columna) as $valor => $nombre) {
            if ((string) $valor === $texto || self::slug($nombre) === self::slug($texto)) {
                return (string) $valor;
            }
        }

        // El slug puede ser más corto que el nombre: "Dispensador" es "Producto Para Dispensador".
        if (isset(self::CON_TABLA[$columna], self::opciones($columna)[self::slug($texto)])) {
            return self::slug($texto);
        }

        return $texto;
    }

    /** Como normalizar(), pero si la categoría o presentación es nueva la agrega a su tabla y devuelve su slug. */
    public static function registrar(string $columna, ?string $texto): ?string
    {
        $valor = self::normalizar($columna, $texto);

        if ($valor === null || ! isset(self::CON_TABLA[$columna]) || self::CON_TABLA[$columna]::query()->where('slug', $valor)->exists()) {
            return $valor;
        }

        return self::CON_TABLA[$columna]::query()->create(['nombre' => $valor])->slug;
    }

    /** @return array<string, string> las que contienen lo escrito y, si no existe igual, la opción de agregarla */
    public static function buscar(string $columna, string $texto): array
    {
        $clave = Str::lower(Str::ascii(Str::squish($texto)));
        $encontradas = array_filter(self::opciones($columna), fn (string $nombre): bool => str_contains(Str::lower(Str::ascii($nombre)), $clave));
        $valor = self::normalizar($columna, $texto);

        return match (true) {
            $valor === null || mb_strlen($valor) > 100 || isset($encontradas[$valor]) || self::slug($valor) === '' => $encontradas,
            isset(self::opciones($columna)[$valor]) => $encontradas + [$valor => self::nombre($columna, $valor)],
            default => $encontradas + [$valor => "Agregar \"{$valor}\""],
        };
    }
}
