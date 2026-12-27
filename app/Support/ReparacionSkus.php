<?php

namespace App\Support;

use App\Models\Categoria;
use App\Models\Etiqueta;
use App\Models\Presentacion;
use App\Models\Sku;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Busca y repara los textos dañados que ya están guardados en los SKU y sus categorías, presentaciones y etiquetas. */
final class ReparacionSkus
{
    private const CATALOGOS = ['Categoría' => Categoria::class, 'Presentación' => Presentacion::class, 'Etiqueta' => Etiqueta::class];

    private const COLUMNAS = ['nombre' => 'nombre', 'descripcion' => 'descripción', 'marca' => 'marca', 'grupo' => 'grupo'];

    /** @var list<array{0: string, 1: string, 2: string}> código, nombre reparado y código del SKU al que quedaría igual: conservan su nombre */
    public array $choques = [];

    private function __construct(private readonly ReparadorTextos $textos) {}

    /** Lo dañado que hay guardado, sin cambiar nada. */
    public static function buscar(): ReparadorTextos
    {
        $textos = new ReparadorTextos;

        foreach (self::CATALOGOS as $titulo => $modelo) {
            foreach ($modelo::query()->orderBy('nombre')->pluck('nombre') as $nombre) {
                $textos->texto($nombre, $titulo);
            }
        }
        foreach (Sku::query()->orderBy('codigo')->get(['id', 'codigo', ...array_keys(self::COLUMNAS), 'caracteristicas']) as $sku) {
            foreach (self::COLUMNAS as $columna => $titulo) {
                if (filled($sku->{$columna})) {
                    $textos->texto($sku->{$columna}, "{$sku->codigo}, {$titulo}", $columna === 'nombre');
                }
            }
            foreach ($sku->caracteristicas ?? [] as $par) {
                $textos->texto($par['nombre'], "{$sku->codigo}, característica");
                $textos->texto($par['valor'], "{$sku->codigo}, característica");
            }
        }

        return $textos;
    }

    /** Guarda reparados todos los que tienen cómo quedar. Los perdidos sin resolver no cambian. */
    public static function aplicar(): self
    {
        $reparacion = new self(new ReparadorTextos);

        DB::transaction(function () use ($reparacion): void {
            foreach (self::CATALOGOS as $modelo) {
                $modelo::query()->get()->each(fn (Categoria|Presentacion|Etiqueta $registro) => $reparacion->catalogo($registro));
            }

            $reparacion->skus();
        });

        return $reparacion;
    }

    private function reparar(string $texto): string
    {
        $reparado = $this->textos->texto($texto, '');

        return $this->textos->estaPerdido($reparado) ? $texto : $reparado;
    }

    /** Cambia también su slug, que salió del nombre dañado. Si la correcta ya existe, sus SKU pasan a ella. */
    private function catalogo(Categoria|Presentacion|Etiqueta $registro): void
    {
        $nombre = Str::squish($this->reparar($registro->nombre));
        $slug = Catalogo::slug($nombre);

        if ($nombre === $registro->nombre || $slug === '') {
            return;
        }

        $modelo = $registro::class;
        $anterior = $registro->slug;
        $correcta = $modelo::query()->whereKeyNot($registro->id)->get()
            ->first(fn (Categoria|Presentacion|Etiqueta $otra): bool => $otra->slug === $slug || Catalogo::slug($otra->nombre) === $slug);

        if ($correcta === null) {
            $final = $anterior === Catalogo::slug($registro->nombre) ? $slug : $anterior;
            $modelo::query()->whereKey($registro->id)->update(['nombre' => $nombre, 'slug' => $final]);
            $this->moverSkus($registro, $anterior, $final);

            return;
        }

        if ($registro instanceof Etiqueta) {
            $correcta->skus()->syncWithoutDetaching($registro->skus()->pluck('skus.id'));
        }

        $this->moverSkus($registro, $anterior, $correcta->slug);
        $idAntiguo = $registro->legacy_id ?? null;
        $registro->delete();

        if ($idAntiguo !== null && $correcta->legacy_id === null) {
            $modelo::query()->whereKey($correcta->id)->update(['legacy_id' => $idAntiguo]);
        }
    }

    /** Las etiquetas van en otra tabla, que cambia sola con su slug. */
    private function moverSkus(Categoria|Presentacion|Etiqueta $registro, string $anterior, string $slug): void
    {
        if (! $registro instanceof Etiqueta && $anterior !== $slug) {
            Sku::query()->where($registro::COLUMNA, $anterior)->update([$registro::COLUMNA => $slug]);
        }
    }

    private function skus(): void
    {
        $skus = Sku::query()->orderBy('codigo')->get();
        $anteriores = $skus->mapWithKeys(fn (Sku $sku): array => [$sku->id => Catalogo::slug($sku->nombre)]);
        $porNombre = [];

        foreach ($skus as $sku) {
            $porNombre[$anteriores[$sku->id]][$sku->id] = $sku;
        }

        foreach ($skus as $sku) {
            foreach (['descripcion', 'marca', 'grupo'] as $columna) {
                if (filled($sku->{$columna})) {
                    $sku->{$columna} = $this->reparar($sku->{$columna});
                }
            }
            if ($sku->caracteristicas) {
                $sku->caracteristicas = array_map(fn (array $par): array => array_map($this->reparar(...), $par), $sku->caracteristicas);
            }

            $nombre = Mayusculas::texto(Str::squish($this->reparar($sku->nombre)));

            if ($nombre !== $sku->nombre) {
                $slug = Catalogo::slug($nombre);
                // Los que ya se llamaban igual antes de reparar no son un problema nuevo.
                $igual = collect($porNombre[$slug] ?? [])->first(fn (Sku $otro): bool => ! $otro->is($sku) && $anteriores[$otro->id] !== $anteriores[$sku->id]
                    && Diferencial::entre(Diferencial::deSku($sku), Diferencial::deSku($otro)) === []);

                if ($igual !== null) {
                    $this->choques[] = [$sku->codigo, $nombre, $igual->codigo];
                } else {
                    unset($porNombre[$anteriores[$sku->id]][$sku->id]);
                    $porNombre[$slug][$sku->id] = $sku;
                    $sku->nombre = $nombre;
                }
            }

            $sku->save();
        }
    }
}
