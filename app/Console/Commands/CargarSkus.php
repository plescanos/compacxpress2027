<?php

namespace App\Console\Commands;

use App\Console\Concerns\MuestraImportacion;
use App\Support\CargaSkus;
use App\Support\LectorTabla;
use Illuminate\Console\Command;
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

        try {
            $carpeta = is_dir($ruta) ? $ruta : dirname($ruta);
            $archivo = is_dir($ruta) ? $this->tabla($ruta, CargaSkus::PRODUCTOS) : (is_file($ruta) ? $ruta : null);

            if ($archivo === null) {
                throw new RuntimeException(is_dir($ruta) ? "No hay productos.csv ni productos.xlsx en {$ruta}" : "No existe el archivo {$ruta}");
            }
            if ($fotos !== null && ! is_dir($fotos)) {
                throw new RuntimeException("No existe la carpeta de fotos {$fotos}");
            }

            $importador = CargaSkus::ejecutar(
                [CargaSkus::PRODUCTOS => $archivo, ...collect(CargaSkus::TABLAS)->map(fn (string $columna, string $tabla): ?string => $this->tabla($carpeta, $tabla))->filter()->all()],
                $prueba,
                $fotos,
            );
        } catch (RuntimeException $error) {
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
}
