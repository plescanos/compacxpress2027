<?php

namespace App\Support;

use App\Enums\PrecioPor;
use App\Models\Sku;

/**
 * Lo que distingue a dos SKU que se llaman igual: pueden repetir el nombre solo si cambia al menos uno de estos datos.
 *
 * @phpstan-type Datos array{presentacion: string, peso: ?float, granel: string, marca: string, etiquetas: string}
 */
final class Diferencial
{
    /** Nombre de cada dato, para decir cuál los distingue. */
    private const NOMBRES = [
        'presentacion' => 'presentación',
        'peso' => 'peso',
        'granel' => 'venta por unidad o a granel',
        'marca' => 'marca',
        'etiquetas' => 'etiquetas',
    ];

    /**
     * @param  iterable<string>  $etiquetas  nombres o slugs
     * @return Datos
     */
    public static function datos(?string $presentacion, ?float $peso, ?PrecioPor $precioPor, ?string $marca, iterable $etiquetas): array
    {
        return [
            'presentacion' => Catalogo::slug((string) $presentacion),
            // Hasta un galón el volumen es 1, así que 3.785 y 1 son el mismo; los tamaños menores se distinguen por la presentación.
            'peso' => $peso === null ? null : round((float) PesoSku::volumen($peso), 3),
            'granel' => ($precioPor ?? PrecioPor::Unidad)->value,
            'marca' => Catalogo::slug((string) $marca),
            'etiquetas' => collect($etiquetas)->map(fn (string $etiqueta): string => Catalogo::slug($etiqueta))->filter()->unique()->sort()->implode(','),
        ];
    }

    /**
     * @param  iterable<string>|null  $etiquetas  las que va a tener, si todavía no se guardan
     * @return Datos
     */
    public static function deSku(Sku $sku, ?iterable $etiquetas = null): array
    {
        return self::datos($sku->presentacion, $sku->peso_kg === null ? null : (float) $sku->peso_kg, $sku->precio_por, $sku->marca, $etiquetas ?? $sku->etiquetas->pluck('slug'));
    }

    /**
     * En qué se distingue el nuevo del que ya existe. Un dato vacío en el nuevo no distingue: puede ser que falte llenarlo.
     *
     * @param  Datos  $nuevo
     * @param  Datos  $otro
     * @return list<string>
     */
    public static function entre(array $nuevo, array $otro): array
    {
        return array_values(array_filter(
            self::NOMBRES,
            fn (string $dato): bool => filled($nuevo[$dato]) && $nuevo[$dato] !== $otro[$dato],
            ARRAY_FILTER_USE_KEY,
        ));
    }
}
