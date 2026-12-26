<?php

namespace App\Console\Commands;

use App\Console\Concerns\MuestraImportacion;
use App\Support\ImportadorSkus;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Importa los productos directamente de la base del extranet antiguo, con las mismas reglas que skus:cargar.
 * Es repetible y nunca escribe en la base antigua. Al repetirla, los datos antiguos reemplazan a los del sistema nuevo.
 */
class ImportLegacySkus extends Command
{
    use MuestraImportacion;

    protected $signature = 'legacy:importar-skus
        {--dry-run : Muestra lo que haría sin guardar nada}
        {--fotos= : Carpeta images/pc/productos del extranet antiguo, para copiar las fotos}
        {--connection=legacy : Conexión de la base antigua}';

    protected $description = 'Importa los productos del extranet antiguo como SKU';

    public function handle(): int
    {
        $prueba = (bool) $this->option('dry-run');
        $fotos = $this->option('fotos');

        if ($fotos !== null && ! is_dir($fotos)) {
            $this->error("No existe la carpeta de fotos: {$fotos}");

            return self::FAILURE;
        }

        $importador = new ImportadorSkus(
            collect(['categoria_productos', 'subcategoria_productos', 'marca', 'status_producto', 'grupo_sku', 'peso_sku'])
                ->mapWithKeys(fn (string $tabla): array => [$tabla => $this->filas($tabla)->keyBy('id')])
                ->all(),
            $fotos,
            copiarFotos: ! $prueba,
        );

        DB::beginTransaction();

        ImportadorSkus::cargarCatalogos($this->filas('categoria_productos'), $this->filas('subcategoria_productos'));
        $this->filas('productos')->each(fn (array $fila) => $importador->importar("id {$fila['id']}", $fila));

        $prueba ? DB::rollBack() : DB::commit();

        $this->mostrar($importador, $prueba);

        return self::SUCCESS;
    }

    /** @return Collection<int, array<string, mixed>> */
    private function filas(string $tabla): Collection
    {
        return DB::connection($this->option('connection'))
            ->table($tabla)
            ->orderBy('id')
            ->get()
            ->map(fn (object $fila): array => (array) $fila);
    }
}
