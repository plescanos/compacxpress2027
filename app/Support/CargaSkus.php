<?php

namespace App\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use RuntimeException;
use Throwable;

/** Carga en bloque de SKU desde archivos: la usan la pantalla "Cargar SKU" y el comando skus:cargar. */
final class CargaSkus
{
    public const PRODUCTOS = 'productos';

    /** Tablas del extranet antiguo que se aceptan => columna que las distingue si el archivo tiene otro nombre. */
    public const TABLAS = [
        'categoria_productos' => 'categoria',
        'subcategoria_productos' => 'subcategoria',
        'marca' => 'marca',
        'status_producto' => 'status',
        'grupo_sku' => 'nombre_grupo',
        'peso_sku' => 'multiplo',
    ];

    /** Columnas de la plantilla => valor de ejemplo. */
    private const PLANTILLA = [
        'codigo' => 'DS-GAL',
        'nombre' => 'Desengrasante de cocina',
        'descripcion' => 'Para planchas y campanas',
        'categoria' => 'Cocina',
        'presentacion' => '1 Galón',
        'marca' => 'Compac',
        'grupo' => 'General',
        'caracteristicas' => 'Tapa: Normal; Etiqueta del envase: A color con diseño',
        'etiquetas' => 'Promoción, Envases',
        'estado' => 'activo',
        'pvp' => 14.38,
        'precio_por' => 'unidad',
        'contenido' => '',
        'iva' => 'general',
        'peso_kg' => 1,
        'factor_flete' => 1,
    ];

    /**
     * Con $prueba hace todo el proceso y lo deshace: el resultado dice qué pasaría.
     *
     * @param  array<string, string>  $archivos  tabla => ruta; `productos` es obligatoria
     * @param  array<int, array<string, string>>  $correcciones  fila de productos => lo que reemplaza a lo del archivo
     */
    public static function ejecutar(array $archivos, bool $prueba, ?string $carpetaFotos = null, array $correcciones = []): ImportadorSkus
    {
        if (! isset($archivos[self::PRODUCTOS])) {
            throw new RuntimeException('Falta el archivo de productos, el que tiene una columna sku o codigo.');
        }

        $delExcel = isset($archivos[ObservacionesSkus::TABLA]) ? ObservacionesSkus::correcciones($archivos[ObservacionesSkus::TABLA], $archivos[self::PRODUCTOS]) : null;
        // Lo escrito después en la revisión manda sobre el Excel.
        $correcciones = array_replace_recursive($delExcel ?? [], $correcciones);

        $tablas = array_map(
            fn (string $archivo): Collection => new Collection(iterator_to_array(LectorTabla::leer($archivo), false)),
            array_diff_key($archivos, [self::PRODUCTOS => true, ObservacionesSkus::TABLA => true]),
        );
        $importador = new ImportadorSkus(array_map(fn (Collection $filas): Collection => $filas->keyBy('id'), $tablas), $carpetaFotos, copiarFotos: ! $prueba, correcciones: $correcciones);
        $importador->corregidasEnExcel = $delExcel === null ? null : count($delExcel);
        $nivel = DB::transactionLevel();
        DB::beginTransaction();

        try {
            ImportadorSkus::cargarCatalogos($tablas['categoria_productos'] ?? [], $tablas['subcategoria_productos'] ?? []);

            foreach (LectorTabla::leer($archivos[self::PRODUCTOS]) as $numero => $fila) {
                $importador->importar($numero, $fila);
            }
            if ($importador->filas() === 0) {
                throw new RuntimeException('El archivo de productos no tiene filas: solo están los nombres de las columnas.');
            }

            $prueba ? DB::rollBack() : DB::commit();
        } catch (Throwable $error) {
            DB::rollBack($nivel);

            throw $error;
        }

        return $importador;
    }

    /**
     * Reconoce qué tabla es cada archivo, por su nombre o por sus columnas.
     *
     * @param  array<string, string>  $archivos  nombre original => ruta
     * @return array<string, string> tabla => ruta
     */
    public static function reconocer(array $archivos): array
    {
        $tablas = [];
        $nombres = [];

        foreach ($archivos as $nombre => $ruta) {
            $tabla = self::tabla($nombre, LectorTabla::columnas($ruta));

            if (isset($tablas[$tabla])) {
                throw new RuntimeException("\"{$nombres[$tabla]}\" y \"{$nombre}\" traen lo mismo ({$tabla}). Deje solo uno.");
            }

            $tablas[$tabla] = $ruta;
            $nombres[$tabla] = $nombre;
        }

        return $tablas;
    }

    /** @param  list<string>  $columnas */
    private static function tabla(string $nombre, array $columnas): string
    {
        if (in_array(ObservacionesSkus::COLUMNA, $columnas, true)) {
            return ObservacionesSkus::TABLA;
        }
        if (array_intersect(['codigo', 'sku'], $columnas) !== []) {
            return self::PRODUCTOS;
        }

        // Al descargar dos veces, el navegador agrega un número: "marca (1).csv".
        $limpio = Str::lower(trim(preg_replace('/\s*\(\d+\)$/', '', pathinfo($nombre, PATHINFO_FILENAME))));

        if (isset(self::TABLAS[$limpio]) && in_array(self::TABLAS[$limpio], $columnas, true)) {
            return $limpio;
        }

        foreach (self::TABLAS as $tabla => $columna) {
            if (in_array($columna, $columnas, true)) {
                return $tabla;
            }
        }

        throw new RuntimeException("No se reconoce \"{$nombre}\". Su primera fila debe tener los nombres de las columnas, y el de productos necesita una columna sku o codigo.");
    }

    /** Guarda en $ruta un Excel para llenar: la primera hoja vacía y la segunda con un ejemplo, que no se carga. */
    public static function plantilla(string $ruta): void
    {
        $titulos = Row::fromValues(array_keys(self::PLANTILLA), (new Style)->setFontBold());
        $excel = new Writer;
        $excel->openToFile($ruta);
        $excel->getCurrentSheet()->setName('SKU');
        $excel->addRow($titulos);
        $excel->addNewSheetAndMakeItCurrent()->setName('Ejemplo');
        $excel->addRow($titulos);
        $excel->addRow(Row::fromValues(array_values(self::PLANTILLA)));
        $excel->close();
    }
}
