<?php

namespace App\Models;

use App\Models\Concerns\ClasificaSkus;
use App\Support\PesoSku;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Cómo viene un SKU: "1 Galón", "20Kg. Dispensador". De su contenido salen el peso propuesto
 * y el precio del envase cuando se vende por kilo o litro.
 *
 * @property ?string $contenido volumen para el flete, 1 hasta un galón y los kilos reales de ahí en adelante; null si no es un tamaño ("Caja x 12")
 * @property bool $volumen_por_revisar falta confirmar el volumen: sale en las observaciones de la carga
 */
#[Fillable(['nombre', 'slug', 'orden', 'contenido', 'volumen_por_revisar', 'legacy_id'])]
class Presentacion extends Model
{
    use ClasificaSkus;

    public const COLUMNA = 'presentacion';

    protected $table = 'presentaciones';

    protected function casts(): array
    {
        return ['contenido' => 'decimal:3', 'volumen_por_revisar' => 'boolean'];
    }

    /**
     * Entre la menor y la mayor de su misma unidad (ml, gr, Kg...); si no hay ninguna, entre las de líquidos o de sólidos.
     *
     * @return ?array{anterior: ?static, texto: string}
     */
    public static function lugarPara(string $nombre, ?self $excepto = null): ?array
    {
        $tamano = PesoSku::desdeTexto($nombre);

        if ($tamano === null) {
            return null;
        }

        $todas = self::ordenadas($excepto);
        $unidad = PesoSku::unidad($nombre);
        $grupo = $todas->filter(fn (self $otra): bool => PesoSku::unidad($otra->nombre) === $unidad);

        if ($grupo->isEmpty()) {
            $grupo = $todas->filter(fn (self $otra): bool => PesoSku::unidad($otra->nombre) !== null && PesoSku::esLiquido($otra->nombre) === PesoSku::esLiquido($nombre));
        }
        if ($grupo->isEmpty()) {
            return null;
        }

        // Las del mismo tamaño quedan juntas: la nueva va después de la última.
        [$menores, $mayores] = $grupo->partition(fn (self $otra): bool => PesoSku::desdeTexto($otra->nombre) <= $tamano);
        $maximo = $menores->max(fn (self $otra): ?float => PesoSku::desdeTexto($otra->nombre));
        $minimo = $mayores->min(fn (self $otra): ?float => PesoSku::desdeTexto($otra->nombre));
        $menor = $menores->last(fn (self $otra): bool => PesoSku::desdeTexto($otra->nombre) === $maximo);
        $mayor = $mayores->first(fn (self $otra): bool => PesoSku::desdeTexto($otra->nombre) === $minimo);
        $posicion = fn (self $buscada): int => (int) $todas->search(fn (self $otra): bool => $otra->is($buscada));

        return match (true) {
            $menor === null => ['anterior' => $todas->get($posicion($mayor) - 1), 'texto' => "antes de {$mayor->nombre}"],
            $mayor === null, $posicion($menor) > $posicion($mayor) => ['anterior' => $menor, 'texto' => "después de {$menor->nombre}"],
            default => ['anterior' => $menor, 'texto' => "entre {$menor->nombre} y {$mayor->nombre}"],
        };
    }

    protected static function booted(): void
    {
        static::saving(function (Presentacion $presentacion): void {
            if (! $presentacion->exists) {
                $presentacion->contenido ??= PesoSku::desdeTexto($presentacion->nombre);
            }

            $presentacion->contenido = PesoSku::volumen($presentacion->contenido === null ? null : (float) $presentacion->contenido);
        });
        // Los SKU que tenían el volumen anterior siguen al nuevo; los que tienen otro propio lo conservan.
        static::updated(function (Presentacion $presentacion): void {
            $anterior = $presentacion->getOriginal('contenido');

            if (! $presentacion->wasChanged('contenido') || $anterior === null || $presentacion->contenido === null) {
                return;
            }

            $presentacion->skus()
                ->when(
                    (float) $anterior === PesoSku::MINIMO,
                    fn (Builder $query): Builder => $query->where('peso_kg', '<=', PesoSku::HASTA_UN_GALON),
                    fn (Builder $query): Builder => $query->where('peso_kg', $anterior),
                )
                ->update(['peso_kg' => $presentacion->contenido]);
        });
    }
}
