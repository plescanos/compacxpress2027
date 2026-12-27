<?php

namespace App\Support;

use App\Models\Sku;
use Illuminate\Support\Str;

/**
 * Características de un SKU, en pares de nombre y valor: "Tapa: Con dispensador", "Etiqueta del envase: Letras llanas".
 *
 * La lista es abierta: cualquiera puede agregar un nombre o un valor desde la pantalla o el archivo. Para no
 * duplicarlos, "Tapa", "TAPAS" y "tapa" son el mismo nombre, y se conserva la forma en que ya estaba escrito.
 *
 * @phpstan-type Par array{nombre: string, valor: string}
 */
final class Caracteristicas
{
    public const LARGO_MAXIMO = 100;

    /** Sugerencias para empezar; se suman a las que ya usan los SKU. */
    private const INICIALES = [
        'Tapa' => ['Normal', 'Con dispensador'],
        'Etiqueta del envase' => ['A color con diseño', 'Letras llanas'],
    ];

    /** Lo que identifica a un nombre, sin contar tildes, mayúsculas, plurales ni artículos. */
    public static function clave(string $nombre): string
    {
        $palabras = array_diff(explode('_', Catalogo::slug($nombre)), ['de', 'del', 'la', 'el', 'los', 'las']);

        return implode('_', preg_replace('/(?<=[a-z]{3})(es|s|e)$/', '', $palabras));
    }

    /** @return array<string, list<string>> nombre => valores, entre los sugeridos y los que ya usa algún SKU */
    public static function conocidas(): array
    {
        $conocidas = self::INICIALES;

        foreach (Sku::query()->whereNotNull('caracteristicas')->distinct()->pluck('caracteristicas') as $pares) {
            self::normalizar($pares, $conocidas);
        }

        return $conocidas;
    }

    /**
     * Pares limpios, sin vacíos ni nombres repetidos, escritos como los ya conocidos. Los nuevos se suman a $conocidas.
     *
     * @param  ?iterable<array{nombre?: ?string, valor?: ?string}>  $pares
     * @param  array<string, list<string>>  $conocidas
     * @return list<Par>
     */
    public static function normalizar(?iterable $pares, array &$conocidas): array
    {
        $limpios = [];

        foreach ($pares ?? [] as $par) {
            $nombre = self::limpiar($par['nombre'] ?? null);
            $valor = self::limpiar($par['valor'] ?? null);

            if (self::clave($nombre) === '' || Catalogo::slug($valor) === '') {
                continue;
            }

            $nombre = self::nombreConocido($nombre, $conocidas) ?? Str::ucfirst($nombre);
            $valor = self::igual($valor, $conocidas[$nombre] ?? []) ?? $valor;

            if (! in_array($valor, $conocidas[$nombre] ?? [], true)) {
                $conocidas[$nombre][] = $valor;
            }

            $limpios[self::clave($nombre)] = ['nombre' => $nombre, 'valor' => $valor];
        }

        return array_values($limpios);
    }

    /** @param  array<string, list<string>>  $conocidas */
    public static function nombreConocido(string $nombre, array $conocidas): ?string
    {
        return array_find(array_map(strval(...), array_keys($conocidas)), fn (string $otro): bool => self::clave($otro) === self::clave($nombre));
    }

    /**
     * El texto de la lista que equivale a este, sin contar mayúsculas ni tildes.
     *
     * @param  list<string>  $textos
     */
    public static function igual(string $texto, array $textos): ?string
    {
        return array_find($textos, fn (string $otro): bool => Catalogo::slug($otro) === Catalogo::slug($texto));
    }

    /** Sin espacios de más ni los signos que separan los pares en el archivo. */
    public static function limpiar(?string $texto): string
    {
        return Str::squish(str_replace([':', ';', '|'], ' ', (string) $texto));
    }

    /**
     * "Tapa: Con dispensador; Color: Rojo", como se escribe en el archivo de carga.
     *
     * @param  ?iterable<Par>  $pares
     */
    public static function texto(?iterable $pares): string
    {
        return collect($pares)->map(fn (array $par): string => "{$par['nombre']}: {$par['valor']}")->implode('; ');
    }

    /**
     * Lo contrario de texto().
     *
     * @return list<Par>
     *
     * @throws FilaInvalida
     */
    public static function desdeTexto(string $texto): array
    {
        $pares = [];

        foreach (preg_split('/\s*[;|\n]\s*/', trim($texto), flags: PREG_SPLIT_NO_EMPTY) as $parte) {
            [$nombre, $valor] = array_map(self::limpiar(...), [...explode(':', $parte, 2), '']);

            if (self::clave($nombre) === '' || Catalogo::slug($valor) === '') {
                throw new FilaInvalida("No se entiende la característica \"{$parte}\". Escriba nombre: valor, por ejemplo \"Tapa: Con dispensador\".");
            }
            if (max(mb_strlen($nombre), mb_strlen($valor)) > self::LARGO_MAXIMO) {
                throw new FilaInvalida('Una característica tiene más de '.self::LARGO_MAXIMO.' caracteres.');
            }
            if (isset($pares[self::clave($nombre)])) {
                throw new FilaInvalida("La característica \"{$nombre}\" está dos veces en la misma fila.");
            }

            $pares[self::clave($nombre)] = ['nombre' => $nombre, 'valor' => $valor];
        }

        return array_values($pares);
    }
}
