<?php

namespace App\Models\Concerns;

use App\Models\Sku;
use App\Support\Catalogo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Para categorías y presentaciones. Los SKU guardan su slug, que no cambia: renombrarla no deja SKU sueltos.
 * El modelo define COLUMNA, la columna de `skus` donde se usa.
 *
 * @property string $nombre
 * @property string $slug
 * @property int $orden
 */
trait ClasificaSkus
{
    protected static function bootClasificaSkus(): void
    {
        static::saving(function (self $registro): void {
            $registro->nombre = Str::squish($registro->nombre);
            $registro->orden ??= (int) static::query()->max('orden') + 10;
        });

        static::creating(function (self $registro): void {
            $base = $registro->slug ?: Catalogo::slug($registro->nombre);
            $registro->slug = $base;

            for ($numero = 2; static::query()->where('slug', $registro->slug)->exists(); $numero++) {
                $registro->slug = "{$base}_{$numero}";
            }
        });
    }

    /** SKU que la usan. */
    public function skus(): Builder
    {
        return Sku::query()->where(static::COLUMNA, $this->slug);
    }
}
