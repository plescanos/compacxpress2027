<?php

namespace App\Support;

use App\Enums\EstadoSku;
use App\Models\ListaProducto;
use App\Models\Sku;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Arma una lista de productos desde un archivo: la tabla `precios_por_cliente` del extranet antiguo (.sql, .csv
 * o .xlsx) o uno sencillo con una columna `codigo`.
 *
 * - `id_p` se busca en skus.legacy_id, que es el productos.id antiguo y lo guarda la carga de SKU. Si ningún SKU lo
 *   tiene y la fila trae `codigo`, se busca por código, salvo que ese SKU ya sea de otro id antiguo: en la tabla
 *   antigua hay códigos repetidos.
 * - `mod_pvp` o `factor_flete`, si viene, es el factor de flete. Solo se guarda en la lista cuando es distinto al del
 *   SKU; si es igual o está vacío, la lista sigue al SKU.
 * - Una fila con `activo` en 0, o vacío en la tabla antigua, no entra en la lista.
 * - Solo agrega: nunca quita lo que la lista ya tiene.
 * - `factor` se ignora a propósito: es el de rentabilidad (precio de compra), NO el factor de flete (mod_pvp).
 *   También se ignoran los precios, porque aquí se calculan (ver PrecioConsumidor).
 */
final class CargaListaProductos
{
    public const EXTENSIONES = ['sql', ...LectorTabla::EXTENSIONES];

    /** @var array<int, ?float> id del SKU => factor de flete propio en la lista (null usa el del SKU), de los que se agregarán */
    public array $porAgregar = [];

    /** @var list<array{int, string, string, float}> fila, código, nombre y factor de los que entran con uno distinto al de su SKU */
    public array $conFactor = [];

    /** Filas cuyo SKU ya está en la lista. */
    public int $yaEstaban = 0;

    /** @var list<array{int, string, string, string}> fila, id_p o código, código y nombre del archivo, de los que no están en SKU */
    public array $noEncontrados = [];

    /** @var list<array{int, string, string}> fila, código y nombre de los que vienen con activo en 0 */
    public array $desactivados = [];

    /** @var list<array{int, string, string}> fila, código y nombre de SKU que entran, pero están inactivos y no se ven */
    public array $skusInactivos = [];

    /** El archivo identifica los productos con el id antiguo y no con el código. */
    public bool $usaIdAntiguo = false;

    private function __construct() {}

    /**
     * Compara el archivo con los SKU y con la lista, sin guardar nada.
     *
     * @param  ?ListaProducto  $lista  a la que se agregarán; null si será nueva
     * @param  ?int  $cliente  id_c que se toma, si el archivo trae varios
     */
    public static function revisar(string $archivo, ?ListaProducto $lista = null, ?int $cliente = null): self
    {
        $filas = self::filas($archivo, $cliente);
        $carga = new self;
        $carga->usaIdAntiguo = array_key_exists('id_p', $filas->first());

        $porId = $carga->usaIdAntiguo ? self::skus('legacy_id', $filas->map(self::idAntiguo(...))) : new Collection;
        $porCodigo = self::skus('codigo', $filas->map(self::codigo(...)));
        $enLista = $lista === null ? [] : $lista->skus()->pluck('skus.id')->flip()->all();
        $vistos = [];

        foreach ($filas as $numero => $fila) {
            $clave = ($carga->usaIdAntiguo ? self::idAntiguo($fila) : self::codigo($fila)) ?? '—';

            if (isset($vistos[$clave])) {
                continue;
            }

            $vistos[$clave] = true;
            $sku = $porId->get(self::idAntiguo($fila) ?? '');

            if ($sku === null) {
                $sku = $porCodigo->get(self::codigo($fila) ?? '');
                // El mismo código en otro id antiguo es otro producto.
                $sku = $carga->usaIdAntiguo && $sku?->legacy_id !== null ? null : $sku;
            }

            if ($sku === null) {
                $carga->noEncontrados[] = [$numero, $clave, trim((string) ($fila['codigo'] ?? $fila['sku'] ?? '')), trim((string) ($fila['nombre'] ?? $fila['nombre_sku'] ?? ''))];
            } elseif (! self::activo($fila)) {
                $carga->desactivados[] = [$numero, $sku->codigo, $sku->nombre];
            } elseif (isset($enLista[$sku->id])) {
                $carga->yaEstaban++;
            } elseif (! array_key_exists($sku->id, $carga->porAgregar)) {
                $factor = self::factor($numero, $fila);
                $carga->porAgregar[$sku->id] = $factor === (float) $sku->factor_flete ? null : $factor;

                if ($carga->porAgregar[$sku->id] !== null) {
                    $carga->conFactor[] = [$numero, $sku->codigo, $sku->nombre, $factor];
                }
                if ($sku->estado !== EstadoSku::Activo) {
                    $carga->skusInactivos[] = [$numero, $sku->codigo, $sku->nombre];
                }
            }
        }

        return $carga;
    }

    /** Guarda lo revisado. */
    public function guardar(ListaProducto $lista): void
    {
        DB::transaction(function () use ($lista): void {
            $lista->save();
            $lista->skus()->syncWithoutDetaching(array_map(fn (?float $factor): array => ['factor_flete' => $factor], $this->porAgregar));
        });
    }

    /** @return Collection<int, array<string, mixed>> */
    private static function filas(string $archivo, ?int $cliente): Collection
    {
        $texto = (string) file_get_contents($archivo);
        $filas = new Collection(iterator_to_array(LectorSql::reconoce($texto) ? LectorSql::leer($texto) : LectorTabla::leer($archivo)));

        if ($filas->isEmpty()) {
            throw new RuntimeException('El archivo no tiene filas de productos.');
        }
        if (array_intersect(['id_p', 'codigo', 'sku'], array_keys($filas->first())) === []) {
            throw new RuntimeException('El archivo necesita una columna id_p (la de precios_por_cliente) o codigo.');
        }

        // La tabla completa trae los productos de todos los clientes: mezclarlos daría una lista equivocada.
        $clientes = $filas->pluck('id_c')->filter()->unique();

        if ($cliente !== null && $clientes->isNotEmpty()) {
            $filas = $filas->filter(fn (array $fila): bool => (int) ($fila['id_c'] ?? 0) === $cliente);

            if ($filas->isEmpty()) {
                throw new RuntimeException("El archivo no trae productos del cliente {$cliente}.");
            }
        } elseif ($clientes->count() > 1) {
            throw new RuntimeException("El archivo trae productos de {$clientes->count()} clientes. Escriba el número (id_c) del que quiere usar.");
        }

        return $filas;
    }

    /**
     * SKU que tienen alguno de estos valores, por ese valor.
     *
     * @param  Collection<int, ?string>  $valores
     * @return Collection<int|string, Sku>
     */
    private static function skus(string $columna, Collection $valores): Collection
    {
        // Por partes, porque la base limita cuántos valores admite una consulta.
        return $valores->filter()->unique()->chunk(500)
            ->flatMap(fn (Collection $parte): Collection => Sku::query()->whereIn($columna, $parte->values())
                ->get(['id', 'legacy_id', 'codigo', 'nombre', 'estado', 'factor_flete']))
            ->keyBy($columna);
    }

    /** @param  array<string, mixed>  $fila */
    private static function idAntiguo(array $fila): ?string
    {
        return trim((string) ($fila['id_p'] ?? '')) ?: null;
    }

    /** @param  array<string, mixed>  $fila */
    private static function codigo(array $fila): ?string
    {
        return Sku::normalizarCodigo((string) ($fila['codigo'] ?? $fila['sku'] ?? ''));
    }

    /**
     * Null si la fila no trae factor de flete. La columna `factor` no cuenta: es la de rentabilidad.
     *
     * @param  array<string, mixed>  $fila
     */
    private static function factor(int $numero, array $fila): ?float
    {
        $texto = str_replace(',', '.', trim((string) ($fila['factor_flete'] ?? $fila['mod_pvp'] ?? '')));

        if ($texto === '' || Str::upper($texto) === 'NULL') {
            return null;
        }
        if (! is_numeric($texto) || $texto < 0 || $texto > Sku::FACTOR_FLETE_MAXIMO) {
            throw new RuntimeException("El factor de flete de la fila {$numero} no es válido: \"{$texto}\". Escriba un número desde 0; 1 es el flete normal.");
        }

        return round((float) $texto, 3);
    }

    /**
     * En la tabla antigua, un `activo` vacío (NULL) es un producto sin marcar en el cliente: no se le vendía.
     * En un archivo sencillo, vacío o sin la columna es activo.
     *
     * @param  array<string, mixed>  $fila
     */
    private static function activo(array $fila): bool
    {
        $activo = Str::lower(trim((string) ($fila['activo'] ?? '')));

        if ($activo === '' || $activo === 'null') {
            return ! array_key_exists('activo', $fila) || ! array_key_exists('id_p', $fila);
        }

        return ! in_array($activo, ['0', 'no', 'inactivo'], true);
    }
}
