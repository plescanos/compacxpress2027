<?php

namespace App\Models;

use App\Support\Catalogo;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;

/**
 * Palabra para buscar y filtrar SKU, además de su categoría: "Promoción", "Envases".
 *
 * @property string $nombre
 * @property string $slug
 */
#[Fillable(['nombre', 'slug'])]
class Etiqueta extends Model
{
    public const LARGO_MAXIMO = 100;

    protected $table = 'etiquetas';

    public function skus(): BelongsToMany
    {
        return $this->belongsToMany(Sku::class, 'etiqueta_sku', 'etiqueta', 'sku_id', 'slug', 'id');
    }

    /** @return array<string, string> slug => nombre de las que usa algún SKU: una mal escrita desaparece al quitarla */
    public static function enUso(): array
    {
        return self::query()->has('skus')->orderBy('nombre')->pluck('nombre', 'slug')->all();
    }

    /**
     * Slugs de los textos, creando las etiquetas que falten. "PROMOCION" y "Promoción" son la misma.
     *
     * @param  iterable<string>  $textos
     * @return list<string>
     */
    public static function registrar(iterable $textos): array
    {
        $slugs = [];

        foreach ($textos as $texto) {
            $nombre = Str::squish($texto);
            $slug = Catalogo::slug($nombre);

            if ($slug !== '') {
                $slugs[$slug] = self::query()->firstOrCreate(['slug' => $slug], ['nombre' => $nombre])->slug;
            }
        }

        return array_values($slugs);
    }
}
