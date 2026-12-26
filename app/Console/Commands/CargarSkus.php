<?php

namespace App\Console\Commands;

use App\Console\Concerns\MuestraImportacion;
use App\Support\ImportadorSkus;
use App\Support\LectorTabla;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Carga SKU en bloque desde un CSV o un Excel.
 *
 * Con una carpeta, usa productos.csv (o .xlsx) y las demás tablas antiguas que encuentre en ella, con su mismo nombre:
 * categoria_productos, subcategoria_productos, marca, status_producto, grupo_sku y peso_sku.
 */
class CargarSkus extends Command
{
    use MuestraImportacion;

    protected $signature = 'skus:cargar
        {archivo : Archivo .csv o .xlsx, o carpeta con productos.csv y las demás tablas}
        {--probar : Revisa el archivo y muestra los errores sin guardar nada}
        {--fotos= : Carpeta con las fotos nombradas en img_file}';

    protected $description = 'Carga o actualiza SKU en bloque desde un CSV o un Excel';

    public function handle(): int
    {
        $prueba = (bool) $this->option('probar');
        $ruta = rtrim($this->argument('archivo'), '/');
        $fotos = $this->option('fotos');

        $nivel = DB::transactionLevel();

        try {
            $carpeta = is_dir($ruta) ? $ruta : dirname($ruta);
            $archivo = is_dir($ruta) ? $this->tabla($ruta, 'productos') : (is_file($ruta) ? $ruta : null);

            if ($archivo === null) {
                throw new RuntimeException(is_dir($ruta) ? "No hay productos.csv ni productos.xlsx en {$ruta}" : "No existe el archivo {$ruta}");
            }
            if ($fotos !== null && ! is_dir($fotos)) {
                throw new RuntimeException("No existe la carpeta de fotos {$fotos}");
            }

            $importador = new ImportadorSkus(
                collect(['categoria_productos', 'subcategoria_productos', 'marca', 'status_producto', 'grupo_sku', 'peso_sku'])
                    ->mapWithKeys(fn (string $tabla): array => [$tabla => $this->filas($carpeta, $tabla)->keyBy('id')])
                    ->all(),
                $fotos,
                copiarFotos: ! $prueba,
            );

            DB::beginTransaction();

            ImportadorSkus::cargarCatalogos($this->filas($carpeta, 'categoria_productos'), $this->filas($carpeta, 'subcategoria_productos'));

            foreach (LectorTabla::leer($archivo) as $numero => $fila) {
                $importador->importar($numero, $fila);
            }

            $prueba ? DB::rollBack() : DB::commit();
        } catch (RuntimeException $error) {
            DB::rollBack($nivel);

            $this->error($error->getMessage());

            return self::FAILURE;
        }

        $this->mostrar($importador, $prueba);

        return self::SUCCESS;
    }

    private function tabla(string $carpeta, string $nombre): ?string
    {
        return collect(LectorTabla::EXTENSIONES)
            ->map(fn (string $extension): string => "{$carpeta}/{$nombre}.{$extension}")
            ->first(fn (string $archivo): bool => is_file($archivo));
    }

    /** @return Collection<int, array<string, mixed>> vacía si la tabla no está en la carpeta */
    private function filas(string $carpeta, string $nombre): Collection
    {
        $archivo = $this->tabla($carpeta, $nombre);

        return $archivo === null ? new Collection : new Collection(iterator_to_array(LectorTabla::leer($archivo), false));
    }
}
