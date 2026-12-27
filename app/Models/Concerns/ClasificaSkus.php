<?php

namespace App\Models\Concerns;

use App\Models\Sku;
use App\Support\Catalogo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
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
    /** Se creó sin decir su orden: si su tamaño dice dónde va, se ubica ahí en lugar de al final. */
    private bool $sinOrden = false;

    protected static function bootClasificaSkus(): void
    {
        static::saving(function (self $registro): void {
            $registro->nombre = Str::squish($registro->nombre);
            $registro->sinOrden = $registro->orden === null;
            $registro->orden ??= (int) static::query()->max('orden') + 10;
        });

        static::creating(function (self $registro): void {
            $base = $registro->slug ?: Catalogo::slug($registro->nombre);
            $registro->slug = $base;

            for ($numero = 2; static::query()->where('slug', $registro->slug)->exists(); $numero++) {
                $registro->slug = "{$base}_{$numero}";
            }
        });

        static::created(function (self $registro): void {
            if ($registro->sinOrden && ($lugar = static::lugarPara($registro->nombre, $registro)) !== null) {
                $registro->ubicarDespuesDe($lugar['anterior']);
            }
        });
    }

    /** @return Collection<int, static> como se ven en las listas */
    public static function ordenadas(?self $excepto = null): Collection
    {
        return static::query()
            ->when($excepto, fn (Builder $query, self $registro): Builder => $query->whereKeyNot($registro->getKey()))
            ->orderBy('orden')->orderBy('nombre')->orderBy('id')
            ->get();
    }

    /**
     * Dónde va una nueva según su nombre. Null si no se puede saber.
     *
     * @return ?array{anterior: ?static, texto: string}
     */
    public static function lugarPara(string $nombre, ?self $excepto = null): ?array
    {
        return null;
    }

    /** La que está justo antes en la lista. */
    public function anterior(): ?static
    {
        $todas = static::ordenadas();
        $posicion = $todas->search(fn (self $registro): bool => $registro->is($this));

        return $posicion ? $todas[$posicion - 1] : null;
    }

    /** La mueve justo después de otra o, con null, al principio. Si no queda un número libre, corre las siguientes. */
    public function ubicarDespuesDe(?self $anterior): void
    {
        DB::transaction(function () use ($anterior): void {
            $otras = static::ordenadas($this);
            $posicion = $anterior === null ? 0 : $otras->search(fn (self $registro): bool => $registro->is($anterior)) + 1;
            $antes = $anterior?->orden ?? 0;
            $despues = $otras->get($posicion)?->orden;

            if ($despues !== null && $despues - $antes < 2) {
                static::query()->whereKey($otras->slice($posicion)->modelKeys())->increment('orden', 10);
                $despues += 10;
            }

            $this->orden = $despues === null ? $antes + 10 : intdiv($antes + $despues, 2);
            $this->saveQuietly();
        });
    }

    /** Con números repetidos no se sabe cuál va primero al arrastrar: los deja distintos, sin cambiar el orden que se ve. */
    public static function separarOrden(): void
    {
        $todas = static::ordenadas();

        if ($todas->unique('orden')->count() < $todas->count()) {
            DB::transaction(fn () => $todas->each(fn (self $registro, int $posicion): int => static::query()->whereKey($registro->getKey())->update(['orden' => ($posicion + 1) * 10])));
        }
    }

    /** SKU que la usan. */
    public function skus(): Builder
    {
        return Sku::query()->where(static::COLUMNA, $this->slug);
    }
}
