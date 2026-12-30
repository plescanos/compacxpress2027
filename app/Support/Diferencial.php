<?php

namespace App\Support;

use App\Enums\PrecioPor;
use App\Models\Sku;
use Illuminate\Support\Str;

/**
 * Lo que distingue a dos SKU que se llaman igual: pueden repetir el nombre solo si cambia al menos uno de estos datos.
 *
 * Cuenta cualquier característica (App\Support\Caracteristicas), también las que se agreguen después.
 * Las etiquetas para buscar y filtrar (Promoción...) no cuentan.
 *
 * @phpstan-type Datos array{armado: string, presentacion: string, peso: ?float, granel: string, marca: string, caracteristicas: array<string, array{nombre: string, valor: string}>}
 */
final class Diferencial
{
    /** Para decirle a la persona qué puede cambiar. */
    public const LISTA = 'presentación, peso, a granel, marca, armado de la caneca u otra característica, como la tapa o la etiqueta del envase';

    /** Nombre de cada dato, para decir cuál los distingue. */
    private const NOMBRES = [
        'armado' => 'armado de la caneca',
        'presentacion' => 'presentación',
        'peso' => 'peso',
        'granel' => 'venta por unidad o a granel',
        'marca' => 'marca',
    ];

    /**
     * @param  ?iterable<array{nombre?: ?string, valor?: ?string}>  $caracteristicas  pueden venir a medio llenar
     * @return Datos
     */
    public static function datos(?string $presentacion, ?float $peso, ?PrecioPor $precioPor, ?string $marca, ?iterable $caracteristicas, ?string $armado = null): array
    {
        $porClave = [];

        foreach ($caracteristicas ?? [] as $par) {
            $clave = Caracteristicas::clave((string) ($par['nombre'] ?? ''));
            $valor = Catalogo::slug((string) ($par['valor'] ?? ''));

            if ($clave !== '' && $valor !== '') {
                $porClave[$clave] = ['nombre' => $par['nombre'], 'valor' => $valor];
            }
        }

        ksort($porClave);

        return [
            // 005 y 007 suelen llamarse igual y cambian en el respirador.
            'armado' => (string) $armado,
            'presentacion' => Catalogo::slug((string) $presentacion),
            // Hasta un galón el volumen es 1, así que 3.785 y 1 son el mismo; los tamaños menores se distinguen por la presentación.
            'peso' => $peso === null ? null : round((float) PesoSku::volumen($peso), 3),
            'granel' => ($precioPor ?? PrecioPor::Unidad)->value,
            'marca' => Catalogo::slug((string) $marca),
            'caracteristicas' => $porClave,
        ];
    }

    /** @return Datos */
    public static function deSku(Sku $sku): array
    {
        return self::datos($sku->presentacion, $sku->peso_kg === null ? null : (float) $sku->peso_kg, $sku->precio_por, $sku->marca, $sku->caracteristicas, $sku->armado);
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
        $distintas = array_filter(
            $nuevo['caracteristicas'],
            fn (array $par, string|int $clave): bool => $par['valor'] !== ($otro['caracteristicas'][$clave]['valor'] ?? null),
            ARRAY_FILTER_USE_BOTH,
        );

        return [...array_values(array_filter(
            self::NOMBRES,
            fn (string $dato): bool => filled($nuevo[$dato]) && $nuevo[$dato] !== $otro[$dato],
            ARRAY_FILTER_USE_KEY,
        )), ...array_map(Str::lcfirst(...), array_column($distintas, 'nombre'))];
    }
}
