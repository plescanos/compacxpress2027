<?php

namespace App\Console\Commands;

use App\Enums\EstadoSku;
use App\Enums\PrecioPor;
use App\Enums\TarifaIva;
use App\Models\Sku;
use App\Support\Catalogo;
use App\Support\PesoSku;
use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\File;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Importa los productos del extranet antiguo como SKU, con sus catálogos convertidos a texto.
 *
 * Es repetible (empareja por legacy_id) y nunca escribe en la base antigua. Al repetirla, los datos
 * antiguos reemplazan a los del sistema nuevo. Los kits no existen allá, así que no se tocan.
 */
class ImportLegacySkus extends Command
{
    protected $signature = 'legacy:importar-skus
        {--dry-run : Muestra lo que haría sin guardar nada}
        {--fotos= : Carpeta images/pc/productos del extranet antiguo, para copiar las fotos}
        {--connection=legacy : Conexión de la base antigua}';

    protected $description = 'Importa los productos del extranet antiguo como SKU';

    /** @var list<array{0: mixed, 1: mixed, 2: string}> */
    private array $problems = [];

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $fotos = $this->option('fotos');

        if ($fotos !== null && ! is_dir($fotos)) {
            $this->error("No existe la carpeta de fotos: {$fotos}");

            return self::FAILURE;
        }

        $categorias = $this->catalogo('categoria_productos');
        $presentaciones = $this->catalogo('subcategoria_productos');
        $marcas = $this->catalogo('marca');
        $estados = $this->catalogo('status_producto');
        $grupos = $this->catalogo('grupo_sku');
        $pesos = $this->catalogo('peso_sku');

        $stats = ['importados' => 0, 'peso_calculado' => 0, 'sin_peso' => 0, 'fotos_copiadas' => 0];
        $codigos = [];

        foreach ($this->legacy('productos')->orderBy('id')->cursor() as $row) {
            $presentacion = $presentaciones->get($row->subcategoria_id);
            $categoria = $categorias->get($row->categoria_id)?->categoria;
            $peso = $this->positivo($pesos->get($row->peso_id)?->multiplo);
            $precioPor = $this->precioPor($row, $categoria);
            $contenido = $precioPor === PrecioPor::Unidad ? null : $this->positivo($presentacion?->volumen_total);

            if ($peso === null) {
                $peso = PesoSku::proponer($row->nombre_sku, $presentacion?->subcategoria, $precioPor, $contenido);
                $stats['peso_calculado'] += $peso === null ? 0 : 1;
            }

            $stats['importados']++;
            $stats['sin_peso'] += $peso === null ? 1 : 0;

            if ($precioPor !== PrecioPor::Unidad && $contenido === null) {
                $this->problem($row, "precio por {$precioPor->value} sin contenido del envase: no se puede calcular su precio");
            }
            if ((float) ($row->mod_pvp ?? 1) !== 1.0 && $row->mod_pvp !== null) {
                $this->problem($row, "tenía factor de flete {$row->mod_pvp}: el sistema nuevo usa solo el peso");
            }

            $sku = Sku::query()->firstOrNew(['legacy_id' => $row->id]);
            $sku->fill([
                'codigo' => $this->codigo($row, $codigos),
                'nombre' => Str::squish((string) $row->nombre_sku) ?: "Producto {$row->id}",
                'descripcion' => $this->texto($row->descripcion_sku ?? null),
                'estado' => $this->estado($row, $estados),
                'categoria' => Catalogo::normalizar('categoria', $categoria),
                'presentacion' => Catalogo::normalizar('presentacion', $presentacion?->subcategoria),
                'marca' => Catalogo::normalizar('marca', $marcas->get($row->marca_id)?->marca),
                'grupo' => Catalogo::normalizar('grupo', $grupos->get($row->grupo_sku_id)?->nombre_grupo),
                'precio_base' => $row->precio_unit_base,
                'precio_por' => $precioPor,
                'contenido' => $contenido,
                'iva' => $this->iva($row),
                'pvp_base' => $row->pvp_sku_base,
                'peso_kg' => $peso,
            ]);

            if ($fotos !== null && ($origen = $this->foto($row, $fotos)) !== null) {
                $stats['fotos_copiadas']++;
                $destino = "skus/antiguo-{$row->id}.".strtolower(pathinfo($origen, PATHINFO_EXTENSION));

                if (! $dryRun) {
                    Storage::disk(Sku::DISCO_FOTOS)->putFileAs('skus', new File($origen), basename($destino));
                    $sku->foto = $destino;
                }
            }

            if (! $dryRun) {
                $sku->save();
            }
        }

        $this->table(['Resultado', 'Cantidad'], collect($stats)->map(fn (int $v, string $k): array => [$k, $v])->values()->all());
        if ($this->problems !== []) {
            $this->warn('Revisar:');
            $this->table(['id antiguo', 'nombre', 'motivo'], $this->problems);
        }
        if ($dryRun) {
            $this->info('Simulación: no se guardó nada.');
        }

        return self::SUCCESS;
    }

    private function legacy(string $tabla): Builder
    {
        return DB::connection($this->option('connection'))->table($tabla);
    }

    /** @return Collection<int, object> */
    private function catalogo(string $tabla): Collection
    {
        return $this->legacy($tabla)->get()->keyBy('id');
    }

    /**
     * El código es único en el sistema nuevo. Uno vacío o repetido recibe el id antiguo y se avisa.
     *
     * @param  array<string, int>  $usados
     */
    private function codigo(object $row, array &$usados): string
    {
        $codigo = Sku::normalizarCodigo($row->sku) ?? '';
        $final = $codigo;

        if ($codigo === '') {
            $final = "SIN-CODIGO-{$row->id}";
            $this->problem($row, "sin código: queda como {$final}");
        } elseif (isset($usados[$codigo]) || Sku::query()->where('codigo', $codigo)->where(fn ($query) => $query->whereNull('legacy_id')->orWhere('legacy_id', '!=', $row->id))->exists()) {
            $final = Str::limit($codigo, 30, '')."-REP-{$row->id}";
            $this->problem($row, "código {$codigo} repetido: queda como {$final}");
        }

        $usados[$final] = $row->id;

        return $final;
    }

    /** Los de dispensador (granel) tenían el precio por kilo, o por litro si son alcohol. */
    private function precioPor(object $row, ?string $categoria): PrecioPor
    {
        if ((int) $row->categoria_id !== config('legacy.categoria_granel_id')) {
            if ((int) ($row->granel_switch ?? 0) === 1) {
                $this->problem($row, "marcado a granel en la categoría \"{$categoria}\": se importa con precio por unidad");
            }

            return PrecioPor::Unidad;
        }

        return Str::contains(Str::lower((string) $row->nombre_sku), 'alcohol') ? PrecioPor::Litro : PrecioPor::Kilo;
    }

    private function iva(object $row): TarifaIva
    {
        $iva = $row->iva_prod === null ? null : (float) $row->iva_prod;

        if ($iva === null) {
            $this->problem($row, 'sin IVA definido: queda con la tarifa general');
        } elseif (! in_array($iva, [0.0, ...config('legacy.iva_general')], true)) {
            $this->problem($row, "IVA {$iva} % no reconocido: queda con la tarifa general");
        }

        return $iva === 0.0 ? TarifaIva::Cero : TarifaIva::General;
    }

    /** @param  Collection<int, object>  $estados */
    private function estado(object $row, Collection $estados): EstadoSku
    {
        $texto = Str::slug((string) $estados->get($row->status_producto_id)?->status);
        $activo = $texto === '' ? (int) $row->status_producto_id === 1 : $texto === 'activo';

        return $activo ? EstadoSku::Activo : EstadoSku::Inactivo;
    }

    /** Ruta de la foto antigua, si el archivo existe y es una imagen permitida. */
    private function foto(object $row, string $carpeta): ?string
    {
        $nombre = basename((string) $row->img_file);

        if ($nombre === '') {
            return null;
        }

        $ruta = rtrim($carpeta, '/')."/{$nombre}";

        if (! is_file($ruta) || ! in_array(mime_content_type($ruta), ['image/jpeg', 'image/png', 'image/webp'], true)) {
            $this->problem($row, "no se encontró la foto \"{$nombre}\" o no es JPG, PNG o WEBP");

            return null;
        }

        return $ruta;
    }

    private function positivo(mixed $valor): ?float
    {
        return is_numeric($valor) && (float) $valor > 0 ? (float) $valor : null;
    }

    private function texto(mixed $valor): ?string
    {
        $texto = trim((string) $valor);

        return $texto === '' ? null : $texto;
    }

    private function problem(object $row, string $motivo): void
    {
        $this->problems[] = [$row->id, $row->nombre_sku, $motivo];
    }
}
