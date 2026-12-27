<?php

namespace App\Models;

use App\Models\Concerns\ClasificaSkus;
use App\Support\PesoSku;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Cómo viene un SKU: "1 Galón", "20Kg. Dispensador". De su contenido salen el peso propuesto
 * y el precio del envase cuando se vende por kilo o litro.
 *
 * @property ?string $contenido volumen para el flete, 1 hasta un galón y los kilos reales de ahí en adelante; null si no es un tamaño ("Caja x 12")
 */
#[Fillable(['nombre', 'slug', 'orden', 'contenido', 'legacy_id'])]
class Presentacion extends Model
{
    use ClasificaSkus;

    public const COLUMNA = 'presentacion';

    protected $table = 'presentaciones';

    protected function casts(): array
    {
        return ['contenido' => 'decimal:3'];
    }

    protected static function booted(): void
    {
        static::saving(function (Presentacion $presentacion): void {
            if (! $presentacion->exists) {
                $presentacion->contenido ??= PesoSku::desdeTexto($presentacion->nombre);
            }

            $presentacion->contenido = PesoSku::volumen($presentacion->contenido === null ? null : (float) $presentacion->contenido);
        });
    }
}
