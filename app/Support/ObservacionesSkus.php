<?php

namespace App\Support;

use App\Models\Sku;
use OpenSpout\Common\Entity\Cell\EmptyCell;
use OpenSpout\Common\Entity\Cell\NumericCell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\AutoFilter;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Writer;
use RuntimeException;

/**
 * Excel con todo lo que hay que revisar de una carga: códigos y nombres repetidos, filas con error y observaciones.
 *
 * Se vuelve a subir junto con los mismos archivos: cada corrección se aplica a su fila del archivo de productos,
 * así que cambiar un código no crea otro SKU ni reemplaza a uno distinto.
 */
final class ObservacionesSkus
{
    /** Nombre con el que CargaSkus reconoce este Excel, y la columna que lo distingue. */
    public const TABLA = 'observaciones';

    public const COLUMNA = 'fila_del_archivo';

    /** Lo que se muestra, sin cambiarlo. */
    private const ACTUALES = ['Fila del archivo', 'Qué revisar', 'Observación', 'Igual a', 'Código', 'Nombre', 'Categoría', 'Presentación', 'Volumen', 'PVP con IVA', 'IVA', 'Estado', 'Marca', 'Características'];

    /** Lo que llena la persona => dato que reemplaza en la fila. */
    private const NUEVAS = [
        'Código nuevo' => 'codigo',
        'Nombre nuevo' => 'nombre',
        'Categoría nueva' => 'categoria',
        'Presentación nueva' => 'presentacion',
        'Volumen nuevo' => 'peso_kg',
        'PVP nuevo' => 'pvp',
        'IVA nuevo' => 'iva',
        'Estado nuevo' => 'estado',
        'Marca nueva' => 'marca',
        'Características nuevas' => 'caracteristicas',
        'Grupo nuevo' => 'grupo',
        'Etiquetas nuevas' => 'etiquetas',
        'Precio por (nuevo)' => 'precio_por',
        'Contenido nuevo' => 'contenido',
        'Factor de flete nuevo' => 'factor_flete',
    ];

    /**
     * Guarda en $ruta el Excel.
     *
     * @param  array<string, string>  $archivos  los mismos de CargaSkus::ejecutar()
     * @param  array<int, array<string, string>>  $correcciones  las ya escritas en la revisión: salen llenas en el Excel
     * @return int filas por revisar; con 0 no se crea el archivo
     */
    public static function descargar(string $ruta, array $archivos, array $correcciones = []): int
    {
        $filas = self::buscar($archivos, $correcciones);

        if ($filas === []) {
            return 0;
        }

        // Filtros y títulos fijos, para trabajar cómodo con muchas filas.
        $titulo = (new Style)->setFontBold();
        $llenar = (new Style)->setFontBold()->setBackgroundColor('FFF2CC');
        $excel = new Writer;
        $excel->openToFile($ruta);
        $excel->getCurrentSheet()->setName('Observaciones');
        $excel->getCurrentSheet()->setSheetView((new SheetView)->setFreezeRow(2));
        $excel->getCurrentSheet()->setAutoFilter(new AutoFilter(0, 1, count(self::ACTUALES) + count(self::NUEVAS) - 1, count($filas) + 1));
        $excel->getCurrentSheet()->setColumnWidthForRange(16, 1, count(self::ACTUALES) + count(self::NUEVAS));
        $excel->getCurrentSheet()->setColumnWidth(34, 2, 4, 6, 14, 16, 22);
        $excel->getCurrentSheet()->setColumnWidth(60, 3);
        $excel->addRow(new Row([
            ...array_map(fn (string $texto): StringCell => new StringCell($texto, $titulo), self::ACTUALES),
            ...array_map(fn (string $texto): StringCell => new StringCell($texto, $llenar), array_keys(self::NUEVAS)),
        ]));

        foreach ($filas as $fila) {
            $excel->addRow(new Row(array_map(self::celda(...), $fila)));
        }

        $excel->addNewSheetAndMakeItCurrent()->setName('Cómo llenarlo');
        $excel->getCurrentSheet()->setColumnWidth(120, 1);

        foreach ([
            '1. Escriba solo en las columnas amarillas ("nuevo" o "nueva"), y solo lo que cambia. Lo que deje vacío se queda como está.',
            '2. Código repetido: escriba un código nuevo en una de las filas. El código nunca se puede repetir.',
            '3. Nombre repetido: escriba otro nombre o algo que lo distinga, como la presentación, el volumen, la marca o una característica.',
            '4. Error: esa fila no se guarda hasta corregir el dato que dice la observación. Las demás observaciones sí se guardan, pero conviene revisarlas.',
            '5. PVP: con IVA incluido. IVA: general o cero. Estado: activo o inactivo. Precio por: unidad, kilo o litro; si es kilo o litro, el contenido es cuánto trae el envase. Factor de flete: 0 no paga flete, 1 paga el normal.',
            '6. Las características se escriben así: Tapa: Con dispensador; Color: Rojo. Las etiquetas se separan con comas. En los dos casos, lo nuevo reemplaza a lo que ya tenía.',
            '7. No cambie las otras columnas: sirven para saber a qué SKU corresponde cada fila. Las que no tienen número de fila son SKU ya guardados que no están en el archivo; se cambian en su pantalla.',
            '8. Al terminar, súbalo en "Cargar SKU" junto con los mismos archivos de antes. Todo se actualiza de una vez.',
        ] as $paso) {
            $excel->addRow(new Row([new StringCell($paso, null)]));
        }

        $excel->close();

        return count($filas);
    }

    /**
     * Lo que se llenó en el Excel, por fila del archivo de productos.
     *
     * @return array<int, array<string, string>>
     */
    public static function correcciones(string $archivo, string $productos): array
    {
        $cambios = [];

        foreach (LectorTabla::leer($archivo) as $fila) {
            $nuevos = [];

            foreach (self::NUEVAS as $titulo => $dato) {
                $texto = trim((string) ($fila[Catalogo::slug($titulo)] ?? ''));

                if ($texto !== '') {
                    $nuevos[$dato] = $texto;
                }
            }
            if ($nuevos === []) {
                continue;
            }

            $numero = (int) ($fila[self::COLUMNA] ?? 0);
            $codigo = (string) Sku::normalizarCodigo((string) ($fila['codigo'] ?? ''));

            if ($numero === 0) {
                throw new RuntimeException("En el Excel de observaciones, {$codigo} es un SKU ya guardado que no está en su archivo: cámbielo en su pantalla y deje vacías sus columnas amarillas.");
            }
            if (isset($cambios[$numero])) {
                throw new RuntimeException("En el Excel de observaciones, la fila {$numero} está dos veces. Deje solo una.");
            }

            $cambios[$numero] = [$codigo, Catalogo::slug((string) ($fila['nombre'] ?? '')), $nuevos];
        }

        return $cambios === [] ? [] : self::ubicar($cambios, $productos);
    }

    /**
     * Comprueba que cada corrección sea de la fila que dice y reconoce el SKU ya guardado, si lo hay.
     *
     * @param  array<int, array{0: string, 1: string, 2: array<string, string>}>  $cambios
     * @return array<int, array<string, string>>
     */
    private static function ubicar(array $cambios, string $productos): array
    {
        $importador = new ImportadorSkus;
        $correcciones = [];
        $vistos = [];

        foreach (LectorTabla::leer($productos) as $numero => $fila) {
            $delArchivo = $importador->identidad($fila);
            $actual = $importador->identidad($importador->reparada($numero, $fila));
            $esPrimero = ! isset($vistos[$actual['codigo']]);
            $vistos[$actual['codigo']] = true;

            if (! isset($cambios[$numero])) {
                continue;
            }

            [$codigo, $nombre, $nuevos] = $cambios[$numero];

            if ($codigo !== $actual['codigo'] || ($actual['nombre'] !== '' && ! in_array($nombre, [Catalogo::slug($actual['nombre']), Catalogo::slug($delArchivo['nombre']), Catalogo::slug(TextoDanado::reparar($delArchivo['nombre']))], true))) {
                break;
            }

            $nuevos['codigo'] = (string) Sku::normalizarCodigo($nuevos['codigo'] ?? null);

            if ($nuevos['codigo'] === '' || $nuevos['codigo'] === $codigo) {
                unset($nuevos['codigo']);
            } elseif ($esPrimero && $actual['id'] === null && $codigo !== '') {
                // Sin id antiguo, el SKU ya guardado solo se reconoce por el código que tenía.
                $guardado = Sku::query()->where('codigo', $codigo)->first();

                if ($guardado !== null && ($nombre === '' || Catalogo::slug($importador->textos->resolver($guardado->nombre)) === $nombre)) {
                    $nuevos['sku_id'] = (string) $guardado->id;
                }
            }

            if ($nuevos !== []) {
                $correcciones[$numero] = [...$nuevos, 'desde_excel' => '1'];
            }

            unset($cambios[$numero]);
        }

        if ($cambios !== []) {
            throw new RuntimeException('La fila '.array_key_first($cambios).' del Excel de observaciones no coincide con su archivo de productos. Suba los mismos archivos con los que lo descargó, y escriba solo en las columnas amarillas.');
        }

        return $correcciones;
    }

    /**
     * @param  array<string, string>  $archivos
     * @param  array<int, array<string, string>>  $correcciones
     * @return list<list<string|float|int|null>>
     */
    private static function buscar(array $archivos, array $correcciones): array
    {
        // Una fila con el código repetido no llega a comparar su nombre: con uno provisional se ven todos sus problemas a la vez.
        $primera = CargaSkus::ejecutar($archivos, prueba: true);
        $provisionales = [];

        foreach ($primera->codigosPorCorregir as [$numero]) {
            $provisionales[$numero] = ['codigo' => "FILA-REPETIDA-{$numero}"];
        }

        $completa = $provisionales === [] ? $primera : CargaSkus::ejecutar($archivos, prueba: true, correcciones: $provisionales);
        $leidas = $completa->leidas;
        $guardados = Sku::query()->with('datosPresentacion')->whereNotIn('id', array_filter(array_column($leidas, 'sku_id')))->get();
        $otros = [];

        foreach ($guardados as $sku) {
            $otros["sku-{$sku->id}"] = ImportadorSkus::resumen($sku);
        }

        [$codigos, $nombres] = [self::mismoCodigo($leidas, $otros, $provisionales), self::mismoNombre($leidas, $otros)];

        // Un código guardado con otro nombre: la fila del archivo reemplazaría a ese SKU.
        $cambiados = array_column($primera->cambiosDeNombre, null, 0);
        $errores = self::errores($primera, $completa);
        $avisos = self::avisos($completa);
        $filas = [];

        foreach ($leidas + $otros as $clave => $dato) {
            $iguales = array_unique([...$codigos[$clave] ?? [], ...$nombres[$clave] ?? []]);
            $textos = array_map(fn (int|string $otra): string => is_int($otra) ? "fila {$otra}" : "{$otros[$otra]['codigo']}, ya guardado", $iguales);

            if (isset($cambiados[$clave]) && ! isset($codigos[$clave])) {
                $codigos[$clave] = [];
                $textos[] = "{$cambiados[$clave][1]}, ya guardado como \"{$cambiados[$clave][2]}\"";
            }

            $motivos = array_keys(array_filter([
                'Código repetido' => isset($codigos[$clave]),
                'Nombre repetido' => isset($nombres[$clave]),
                // El código repetido ya es un error: solo se agrega si tiene otro.
                'Error' => count($errores[$clave] ?? []) > (isset($provisionales[$clave], $codigos[$clave]) ? 1 : 0),
                'Observación' => isset($avisos[$clave]),
            ]));

            if ($motivos === [] && ! isset($correcciones[$clave])) {
                continue;
            }

            $filas[] = [
                is_int($clave) ? $clave : null,
                $motivos === [] ? 'Corregido en la revisión' : implode('; ', $motivos),
                implode(' ', [...$errores[$clave] ?? [], ...$avisos[$clave] ?? []]),
                implode('; ', $textos),
                $dato['codigo'], $dato['nombre'], $dato['categoria'] ?? null, $dato['presentacion'] ?? null, $dato['volumen'] ?? null, $dato['pvp'] ?? null,
                $dato['iva'] ?? null, $dato['estado'] ?? null, $dato['marca'] ?? null, $dato['caracteristicas'] ?? null,
                ...array_map(fn (string $campo): ?string => $correcciones[$clave][$campo] ?? null, array_values(self::NUEVAS)),
            ];
        }

        // Por motivo, y los repetidos junto a su igual.
        $orden = fn (array $fila): array => match (true) {
            str_starts_with($fila[1], 'Código') => [0, $fila[4], $fila[0] ?? PHP_INT_MAX],
            str_starts_with($fila[1], 'Nombre') => [1, Catalogo::slug($fila[5]), $fila[0] ?? PHP_INT_MAX],
            str_starts_with($fila[1], 'Error') => [2, '', $fila[0]],
            default => [3, '', $fila[0]],
        };
        usort($filas, fn (array $a, array $b): int => $orden($a) <=> $orden($b));

        return $filas;
    }

    /**
     * Por qué no se guarda cada fila, sin contar los repetidos, que ya dicen a cuál son iguales.
     *
     * @return array<int, list<string>>
     */
    private static function errores(ImportadorSkus $primera, ImportadorSkus $completa): array
    {
        $identicas = array_column($completa->nombresRepetidos, null, 0);
        $motivos = [];

        foreach ($primera->codigosPorCorregir as [$numero, , $motivo]) {
            $motivos[$numero][] = $motivo;
        }
        foreach ($completa->errores as [$numero, , $motivo]) {
            if (! isset($identicas[$numero]) && ! in_array($motivo, $motivos[$numero] ?? [], true)) {
                $motivos[$numero][] = $motivo;
            }
        }

        return $motivos;
    }

    /** @return array<int, list<string>> lo que conviene revisar de las filas que sí se entienden */
    private static function avisos(ImportadorSkus $completa): array
    {
        $avisos = [];

        foreach ([...$completa->avisos, ...$completa->volumenesPorRevisar, ...$completa->fletesPorRevisar] as [$numero, , $motivo]) {
            $avisos[$numero][] = $motivo;
        }
        foreach ($completa->leidas as $numero => $dato) {
            // Sin diferencial, la fila tuvo un error antes de llegar a su precio.
            if (isset($dato['diferencial'])) {
                $avisos[$numero] = [
                    ...$avisos[$numero] ?? [],
                    ...($dato['pvp'] === null ? ['No tiene precio: no se podrá vender hasta que lo tenga.'] : []),
                    ...($dato['volumen'] === null && $dato['paga_flete'] ? ['No tiene volumen: no se le podrá calcular el flete.'] : []),
                ];
            }
        }

        return array_filter($avisos);
    }

    /**
     * @param  array<int, array<string, mixed>>  $leidas
     * @param  array<string, array<string, mixed>>  $otros
     * @param  array<int, mixed>  $rechazadas  filas que no se guardan por su código: sin una de ellas, es solo el SKU que la fila actualiza
     * @return array<int|string, list<int|string>> clave => las otras con el mismo código
     */
    private static function mismoCodigo(array $leidas, array $otros, array $rechazadas): array
    {
        $grupos = [];

        foreach ($leidas + $otros as $clave => $dato) {
            if ($dato['codigo'] !== '') {
                $grupos[$dato['codigo']][] = $clave;
            }
        }

        $iguales = [];

        foreach (array_filter($grupos, fn (array $grupo): bool => count($grupo) > 1 && array_intersect($grupo, array_keys($rechazadas)) !== []) as $grupo) {
            foreach ($grupo as $clave) {
                $iguales[$clave] = array_values(array_diff($grupo, [$clave]));
            }
        }

        return $iguales;
    }

    /**
     * Con la misma regla de la revisión: se llaman igual y nada los distingue. Solo cuentan si alguno está en el archivo.
     *
     * @param  array<int, array<string, mixed>>  $leidas
     * @param  array<string, array<string, mixed>>  $otros
     * @return array<int|string, list<int|string>> clave => las otras con el mismo nombre
     */
    private static function mismoNombre(array $leidas, array $otros): array
    {
        $grupos = [];

        // Los ya guardados van primero: la fila nueva es la que debe distinguirse.
        foreach ($otros + $leidas as $clave => $dato) {
            if (isset($dato['diferencial'])) {
                $grupos[Catalogo::slug($dato['nombre'])][] = [$clave, $dato['diferencial']];
            }
        }

        $iguales = [];

        foreach ($grupos as $grupo) {
            foreach ($grupo as $posicion => [$clave, $diferencial]) {
                foreach (array_slice($grupo, 0, $posicion) as [$otra, $anterior]) {
                    if (is_int($clave) && Diferencial::entre($diferencial, $anterior) === []) {
                        $iguales[$clave][] = $otra;
                        $iguales[$otra][] = $clave;
                    }
                }
            }
        }

        return $iguales;
    }

    /** Como texto, para que un código no pierda sus ceros ni Excel lo tome por una fórmula. */
    private static function celda(string|float|int|null $valor): EmptyCell|NumericCell|StringCell
    {
        return match (true) {
            $valor === null || $valor === '' => new EmptyCell(null, null),
            is_string($valor) => new StringCell($valor, (new Style)->setShouldWrapText()),
            default => new NumericCell($valor, null),
        };
    }
}
