<?php

namespace App\Support;

use App\Enums\EstadoSku;
use App\Enums\PrecioPor;
use App\Enums\TarifaIva;
use App\Models\Categoria;
use App\Models\Etiqueta;
use App\Models\Presentacion;
use App\Models\Sku;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Convierte filas de productos en SKU, vengan de un archivo o de la base del extranet antiguo.
 *
 * - Acepta las columnas de la tabla `productos` (sku, nombre_sku, categoria_id...) o nombres sencillos (codigo, nombre, categoria...).
 * - Empareja por id antiguo y, si no hay, por código: repetir la carga actualiza y no duplica.
 * - Una columna que no viene, o una celda vacía, no cambia lo que el SKU ya tiene.
 * - El precio es el PVP, con IVA incluido. En la tabla antigua sale de pvp_sku_base, que es por envase completo.
 * - Si viene sin IVA (precio_sin_iva, o precio_base de la primera plantilla), se le suma.
 * - El factor de flete sale de factor_flete o, en la tabla antigua, de mod_pvp: 0 no paga flete y 1 paga el normal.
 * - No usa precio_unit_base ni factor_precio: eran del cálculo antiguo. Si vienen, se ignoran.
 * - Una fila con error no se guarda; las demás sí.
 */
final class ImportadorSkus
{
    /** Nombres aceptados para cada dato, en orden de preferencia. */
    private const COLUMNAS = [
        'id' => ['id', 'legacy_id'],
        'codigo' => ['codigo', 'sku'],
        'nombre' => ['nombre', 'nombre_sku'],
        'descripcion' => ['descripcion', 'descripcion_sku'],
        'categoria' => ['categoria'],
        'presentacion' => ['presentacion'],
        'marca' => ['marca'],
        'caracteristicas' => ['caracteristicas', 'caracteristica'],
        'grupo' => ['grupo', 'nombre_grupo'],
        'estado' => ['estado', 'status'],
        'pvp' => ['pvp', 'precio_con_iva'],
        'precio_sin_iva' => ['precio_sin_iva', 'precio_base'],
        'precio_por' => ['precio_por'],
        'contenido' => ['contenido'],
        'iva' => ['iva', 'iva_prod'],
        'precio_antiguo' => ['pvp_sku_base'],
        'peso_kg' => ['peso_kg', 'peso', 'volumen'],
        'factor_flete' => ['factor_flete', 'mod_pvp'],
        'etiquetas' => ['etiquetas', 'etiqueta'],
        'foto' => ['foto', 'img_file'],
    ];

    /** Columnas de las tablas antiguas que tienen texto. */
    private const TEXTOS_DE_TABLAS = ['categoria', 'subcategoria', 'marca', 'nombre_grupo'];

    /** Datos del SKU que son texto: se reparan si traen símbolos dañados. El código no, porque es lo que identifica al SKU. */
    private const TEXTOS = ['nombre', 'descripcion', 'categoria', 'presentacion', 'marca', 'grupo', 'caracteristicas', 'etiquetas'];

    /** @var array{nuevos: int, actualizados: int, sin_cambios: int, con_error: int, codigos_repetidos: int, nombres_repetidos: int, sin_precio: int, peso_calculado: int, sin_peso: int, fotos_copiadas: int} */
    public array $totales = ['nuevos' => 0, 'actualizados' => 0, 'sin_cambios' => 0, 'con_error' => 0, 'codigos_repetidos' => 0, 'nombres_repetidos' => 0, 'sin_precio' => 0, 'peso_calculado' => 0, 'sin_peso' => 0, 'fotos_copiadas' => 0];

    /** @var list<array{0: int|string, 1: string, 2: string}> fila, código y motivo de las que no se guardaron */
    public array $errores = [];

    /** @var list<array{0: int|string, 1: string, 2: string}> guardadas, pero con algo que revisar */
    public array $avisos = [];

    /** @var list<array{0: int|string, 1: string, 2: string}> SKU con un volumen por confirmar; en pantalla, solo para IT */
    public array $volumenesPorRevisar = [];

    /** @var list<array{0: int|string, 1: string, 2: string}> SKU con mod_pvp vacío en la tabla antigua; en pantalla, solo para IT */
    public array $fletesPorRevisar = [];

    /** @var array<string, int> subcategorías antiguas que no son un tamaño y pasan a etiqueta => SKU que las tenían */
    public array $etiquetadas = [];

    /** @var list<array{0: int|string, 1: string, 2: string}> de los errores, los que se arreglan con otro código */
    public array $codigosPorCorregir = [];

    /** @var list<array{0: int|string, 1: string, 2: string, 3: string}> fila, código, nombre y código del otro SKU que se llama igual y no se distingue en nada; no se guardan */
    public array $nombresRepetidos = [];

    /** @var array<int|string, int> fila => SKU que ya existía antes de la carga y tiene ese código o ese nombre */
    public array $existentes = [];

    /** @var array<int|string, array{nombre: string, presentacion: ?string, marca: ?string, peso_kg: ?float, caracteristicas: list<array{nombre: string, valor: string}>}> fila de => lo que tiene, para agregarle un diferencial */
    public array $sinDiferencial = [];

    /** Textos del archivo con símbolos dañados y cómo quedan. */
    public readonly ReparadorTextos $textos;

    /** @var array<int|string, array<string, mixed>> fila => código y nombre que trae el archivo y, si se entendió, lo demás de resumen() */
    public array $leidas = [];

    /** Filas con cambios en el Excel de observaciones; null si no se subió. */
    public ?int $corregidasEnExcel = null;

    /** @var array<string, array<int, array{0: string, 1: array<string, mixed>}>>|null nombre => código y datos de Diferencial de cada SKU que lo tiene, por id */
    private ?array $porNombre = null;

    /** @var array<int, true> SKU que ya existían antes de la carga */
    private array $previos = [];

    /** @var list<array{0: int|string, 1: string, 2: string, 3: string}> fila, código, nombre actual y nombre del archivo: quizá el código es de otro SKU */
    public array $cambiosDeNombre = [];

    /** @var list<array{0: int|string, 1: string, 2: float, 3: float}> fila, código, precio anterior y precio nuevo */
    public array $cambiosDePrecio = [];

    /** @var array<string, int> tablas antiguas que no se cargaron => filas que tenían un id de ellas */
    public array $tablasQueFaltan = [];

    /** @var array<string, list<string>>|null nombre => valores, con los que va trayendo el archivo */
    private ?array $caracteristicasConocidas = null;

    /** @var array<string, int|string> código => fila donde ya salió */
    private array $vistos = [];

    /**
     * @param  array<string, Collection<int|string, array<string, mixed>>>  $catalogos  tablas antiguas por id: categoria_productos, subcategoria_productos, marca, status_producto, grupo_sku y peso_sku
     * @param  array<int|string, array<string, string>>  $correcciones  fila => lo que reemplaza a lo del archivo
     */
    public function __construct(private array $catalogos = [], private ?string $carpetaFotos = null, private bool $copiarFotos = true, private array $correcciones = [])
    {
        $this->textos = new ReparadorTextos;
        $this->catalogos = array_map(
            fn (Collection $filas, string $tabla): Collection => $filas->map(fn (array $fila): array => $this->textos->fila($fila, self::TEXTOS_DE_TABLAS, "tabla {$tabla}")),
            $catalogos,
            array_keys($catalogos),
        );
        $this->catalogos = array_combine(array_keys($catalogos), $this->catalogos);
    }

    /**
     * Categorías y presentaciones de las tablas antiguas: crea las que falten y completa las demás, sin cambiar su orden.
     *
     * @param  iterable<array<string, mixed>>  $categorias  filas de categoria_productos
     * @param  iterable<array<string, mixed>>  $presentaciones  filas de subcategoria_productos
     */
    public static function cargarCatalogos(iterable $categorias, iterable $presentaciones): void
    {
        $textos = new ReparadorTextos;

        foreach ($categorias as $fila) {
            $fila = $textos->fila($fila, self::TEXTOS_DE_TABLAS, '');
            self::guardarCatalogo(Categoria::class, $fila, $fila['categoria'] ?? null, [
                'slug' => $fila['slug'] ?? null,
                'orden' => $fila['orden'] ?? null,
                'imagen' => $fila['image_file'] ?? null,
                'color' => isset($fila['color_barra']) ? Str::lower(ltrim((string) $fila['color_barra'], '#')) : null,
            ]);
        }

        foreach ($presentaciones as $fila) {
            $fila = $textos->fila($fila, self::TEXTOS_DE_TABLAS, '');
            $contenido = self::contenidoAntiguo($fila);

            // Las que no son un tamaño ni están registradas ("Saco" sí lo está) pasan a etiquetas de cada SKU.
            if ($contenido !== null || Presentacion::query()->where('legacy_id', $fila['id'] ?? 0)->exists()) {
                self::guardarCatalogo(Presentacion::class, $fila, $fila['subcategoria'] ?? null, [
                    'orden' => $fila['orden_id'] ?? null,
                    'contenido' => $contenido,
                    'volumen_por_revisar' => (float) ($fila['volumen_total'] ?? 0) === 1.0 && PesoSku::volumen($contenido) > 1,
                ]);
            }
        }
    }

    /**
     * Kilos o litros de una subcategoría antigua. `volumen_total` solo los trae en las de dispensador; en las demás es 1,
     * porque ahí multiplicaba el precio por kilo del envase: ese 1 no es un peso y no se copia.
     *
     * @param  array<string, mixed>  $fila
     */
    private static function contenidoAntiguo(array $fila): ?float
    {
        $volumen = (float) ($fila['volumen_total'] ?? 0);

        return $volumen > 1 ? $volumen : PesoSku::desdeTexto((string) ($fila['subcategoria'] ?? ''));
    }

    /**
     * @param  class-string<Categoria|Presentacion>  $modelo
     * @param  array<string, mixed>  $fila
     * @param  array<string, mixed>  $datos
     */
    private static function guardarCatalogo(string $modelo, array $fila, mixed $nombre, array $datos): void
    {
        $slug = Catalogo::normalizar($modelo::COLUMNA, (string) $nombre);

        if ($slug === null) {
            return;
        }

        $registro = (filled($fila['id'] ?? null) ? $modelo::query()->where('legacy_id', $fila['id'])->first() : null)
            ?? $modelo::query()->where('slug', $slug)->first()
            ?? new $modelo(['nombre' => $nombre]);

        // El slug ya lo usan los SKU, y el volumen y el orden pudieron cambiarse en la pantalla: solo se toman del archivo al crearla.
        if ($registro->exists) {
            unset($datos['slug'], $datos['orden'], $datos['volumen_por_revisar']);
        }
        // Un volumen ya guardado manda: pudo corregirse en la pantalla.
        if ($registro instanceof Presentacion && $registro->contenido !== null) {
            unset($datos['contenido']);
        }

        $registro->fill(array_filter($datos, fn (mixed $valor): bool => filled($valor)));
        $registro->legacy_id ??= $fila['id'] ?? null;
        $registro->save();
    }

    /** Con los símbolos reparados: "limÃ³n" guardado y "limón" en el archivo son el mismo nombre. */
    private function claveDeNombre(?string $nombre): string
    {
        return Catalogo::slug($this->textos->resolver((string) $nombre));
    }

    private function indexarNombres(): void
    {
        if ($this->porNombre !== null) {
            return;
        }

        $this->porNombre = [];

        foreach (Sku::query()->get() as $sku) {
            $this->porNombre[$this->claveDeNombre($sku->nombre)][$sku->id] = [$sku->codigo, Diferencial::deSku($sku)];
            $this->previos[$sku->id] = true;
        }
    }

    /**
     * Si otro SKU se llama igual y nada los distingue, la fila no se guarda. Uno que ya estaba así antes de la carga
     * se puede seguir actualizando.
     *
     * @param  array<string, mixed>  $diferencial
     */
    private function esIdentico(int|string $numero, Sku $sku, array $diferencial): bool
    {
        $nombre = Catalogo::slug($sku->nombre);
        $anterior = $sku->exists ? $this->claveDeNombre($sku->getOriginal('nombre')) : null;

        if ($anterior === $nombre && ($this->porNombre[$nombre][$sku->id][1] ?? null) === $diferencial) {
            return false;
        }

        foreach ($this->porNombre[$nombre] ?? [] as $id => [$codigo, $datos]) {
            if ($id === $sku->id || Diferencial::entre($diferencial, $datos) !== []) {
                continue;
            }

            $this->totales['con_error']++;
            $this->totales['nombres_repetidos']++;
            $this->errores[] = [$numero, $sku->codigo, "Se llama igual que {$codigo} y nada los distingue: cambie el nombre o agregue un diferencial (".Diferencial::LISTA.').'];
            $this->nombresRepetidos[] = [$numero, $sku->codigo, $sku->nombre, $codigo];
            $this->sinDiferencial[$numero] = [
                'nombre' => $sku->nombre,
                'presentacion' => $sku->presentacion,
                'marca' => $sku->marca,
                'peso_kg' => $sku->peso_kg === null ? null : (float) $sku->peso_kg,
                'caracteristicas' => $sku->caracteristicas ?? [],
            ];
            if (isset($this->previos[$id])) {
                $this->existentes[$numero] = $id;
            }

            return true;
        }

        if ($anterior !== null) {
            unset($this->porNombre[$anterior][$sku->id]);
        }

        return false;
    }

    /**
     * Un código nuevo escrito en el Excel de observaciones no puede ser el de otro SKU guardado: lo reemplazaría.
     *
     * @param  array<string, mixed>  $diferencial
     */
    private function reemplazaAOtro(int|string $numero, Sku $sku, string $nombreAnterior, array $diferencial): bool
    {
        $correccion = $this->correcciones[$numero] ?? [];

        if (! isset($correccion['desde_excel'], $correccion['codigo']) || (int) ($correccion['sku_id'] ?? 0) === $sku->id) {
            return false;
        }

        // Al subir otra vez el mismo Excel, ese código ya es de este mismo SKU.
        if ($this->claveDeNombre($nombreAnterior) === Catalogo::slug($sku->nombre) && Diferencial::deSku(Sku::query()->findOrFail($sku->id)) === $diferencial) {
            return false;
        }

        $this->totales['con_error']++;
        $error = [$numero, $sku->codigo, "El código nuevo ya es de otro SKU: \"{$nombreAnterior}\"."];
        $this->errores[] = $error;
        $this->codigosPorCorregir[] = $error;

        return true;
    }

    /** @return list<string> códigos que salieron en el archivo */
    public function codigos(): array
    {
        return array_map(strval(...), array_keys($this->vistos));
    }

    /** Filas leídas, se hayan guardado o no. */
    public function filas(): int
    {
        return $this->totales['nuevos'] + $this->totales['actualizados'] + $this->totales['sin_cambios'] + $this->totales['con_error'];
    }

    /**
     * Lo que identifica a una fila del archivo.
     *
     * @param  array<string, mixed>  $fila
     * @return array{id: ?string, codigo: string, nombre: string}
     */
    public function identidad(array $fila): array
    {
        return [
            'id' => $this->dato($fila, 'id'),
            'codigo' => (string) Sku::normalizarCodigo($this->dato($fila, 'codigo')),
            'nombre' => Str::squish((string) $this->dato($fila, 'nombre')),
        ];
    }

    /** @return array{sku_id: ?int, codigo: ?string, nombre: ?string, categoria: ?string, presentacion: ?string, volumen: ?float, paga_flete: bool, pvp: ?float, iva: string, estado: string, marca: ?string, caracteristicas: string, diferencial: array<string, mixed>} */
    public static function resumen(Sku $sku): array
    {
        return [
            'sku_id' => $sku->id,
            'codigo' => $sku->codigo,
            'nombre' => $sku->nombre,
            'categoria' => Catalogo::nombre('categoria', $sku->categoria),
            'presentacion' => Catalogo::nombre('presentacion', $sku->presentacion),
            'volumen' => $sku->peso(),
            'paga_flete' => $sku->pagaFlete(),
            'pvp' => $sku->precioConIva(),
            'iva' => $sku->iva->value,
            'estado' => $sku->estado->value,
            'marca' => $sku->marca,
            'caracteristicas' => Caracteristicas::texto($sku->caracteristicas),
            'diferencial' => Diferencial::deSku($sku),
        ];
    }

    /**
     * La fila con sus textos reparados.
     *
     * @param  array<string, mixed>  $fila
     * @return array<string, mixed>
     */
    public function reparada(int|string $numero, array $fila): array
    {
        $columnas = array_merge(['subcategoria'], ...array_values(array_intersect_key(self::COLUMNAS, array_flip(self::TEXTOS))));

        return $this->textos->fila($fila, $columnas, is_int($numero) ? "fila {$numero}" : $numero);
    }

    /** @param  array<string, mixed>  $fila */
    public function importar(int|string $numero, array $fila): void
    {
        $fila = $this->reparada($numero, $fila);
        $identidad = $this->identidad($fila);
        $this->leidas[$numero] = ['codigo' => $identidad['codigo'], 'nombre' => $identidad['nombre']];
        $fila = [...$fila, ...$this->correcciones[$numero] ?? []];
        $this->indexarNombres();
        $dato = fn (string $campo): ?string => $this->dato($fila, $campo);
        $codigo = Sku::normalizarCodigo($dato('codigo'));

        try {
            [$sku, $datos] = $this->preparar($numero, $fila, $codigo);
            $etiquetas = $this->etiquetas($fila);
        } catch (FilaInvalida $error) {
            $this->totales['con_error']++;
            $this->errores[] = [$numero, $codigo ?? '—', $error->getMessage()];
            if ($error->porCodigo) {
                $this->codigosPorCorregir[] = [$numero, $codigo ?? '—', $error->getMessage()];
            }

            return;
        }

        $nuevo = ! $sku->exists;
        $precioAnterior = $sku->precioConIva();
        $nombreAnterior = $sku->nombre;
        $porId = ! $nuevo && isset($datos['legacy_id']) && $sku->legacy_id === $datos['legacy_id'];
        // Un texto con letras perdidas no reemplaza a uno ya guardado, que pudo corregirse a mano.
        $sku->fill(array_filter($datos, fn (mixed $valor, string $campo): bool => $nuevo || ! is_string($valor) || blank($sku->{$campo}) || ! $this->textos->estaPerdido($valor), ARRAY_FILTER_USE_BOTH));

        if ($sku->peso_kg === null) {
            $sku->peso_kg = PesoSku::proponer($sku->presentacion, $sku->precio_por, $sku->contenido === null ? null : (float) $sku->contenido)
                ?? PesoSku::volumen(PesoSku::desdeTexto($sku->nombre));
            $contador = $sku->peso_kg === null ? 'sin_peso' : 'peso_calculado';
        }

        $sku->seguirArmado();
        $diferencial = Diferencial::deSku($sku);
        $this->leidas[$numero] = [...self::resumen($sku), 'codigo' => $identidad['codigo'], 'nombre' => $identidad['nombre'] ?: $sku->nombre];

        if (! $nuevo && ! $porId && $this->reemplazaAOtro($numero, $sku, $nombreAnterior, $diferencial)) {
            return;
        }
        if ($this->esIdentico($numero, $sku, $diferencial)) {
            return;
        }
        if (isset($contador)) {
            $this->totales[$contador]++;
        }

        if ($sku->precioConIva() === null) {
            $this->totales['sin_precio']++;
        }

        $cambia = $sku->isDirty();
        $sku->save();
        $this->porNombre[Catalogo::slug($sku->nombre)][$sku->id] = [$sku->codigo, $diferencial];

        if (! $nuevo && ! $porId && $this->claveDeNombre($nombreAnterior) !== Catalogo::slug($sku->nombre)) {
            $this->cambiosDeNombre[] = [$numero, $sku->codigo, $nombreAnterior, $sku->nombre];
            $this->existentes[$numero] = $sku->id;
        }
        if (! $nuevo && $precioAnterior !== null && $sku->precioConIva() !== $precioAnterior) {
            $this->cambiosDePrecio[] = [$numero, $sku->codigo, $precioAnterior, (float) $sku->precioConIva()];
        }

        if ($etiquetas !== null) {
            $cambia = $sku->etiquetar($etiquetas) || $cambia;
        }
        if (($subcategoria = $this->subcategoriaSinTamano($fila)) !== null) {
            $this->etiquetadas[$subcategoria] = ($this->etiquetadas[$subcategoria] ?? 0) + 1;
            $cambia = $sku->etiquetar([$subcategoria], conservar: true) || $cambia;
        }

        // Un volumen escrito en el Excel de observaciones ya fue revisado.
        if ($sku->datosPresentacion?->volumen_por_revisar && ! isset($this->correcciones[$numero]['desde_excel'], $this->correcciones[$numero]['peso_kg'])) {
            $volumen = $sku->peso() === null ? 'sin volumen' : 'en '.(float) $sku->peso();
            $this->volumenesPorRevisar[] = [$numero, $sku->codigo, "\"{$sku->datosPresentacion->nombre}\" tenía 1 en la tabla antigua, pero trae más. Quedó {$volumen}."];
        }

        // En la fórmula antigua, un mod_pvp vacío contaba como 0: ese producto no pagaba flete. Aquí no se cambia solo, se avisa.
        if (array_key_exists('mod_pvp', $fila) && $dato('factor_flete') === null && $sku->pagaFlete()) {
            $this->fletesPorRevisar[] = [$numero, $sku->codigo, 'mod_pvp está vacío: en el extranet antiguo no sumaba flete. Quedó con factor '.(float) $sku->factor_flete.'.'];
        }

        $fotoNueva = $this->copiarFoto($numero, $sku, $dato('foto'));

        $this->totales[match (true) {
            $nuevo => 'nuevos',
            $cambia || $fotoNueva => 'actualizados',
            default => 'sin_cambios',
        }]++;
    }

    /**
     * @param  array<string, mixed>  $fila
     * @return array{0: Sku, 1: array<string, mixed>}
     */
    private function preparar(int|string $numero, array $fila, ?string $codigo): array
    {
        $dato = fn (string $campo): ?string => $this->dato($fila, $campo);

        if ($codigo === null) {
            throw new FilaInvalida('No tiene código.', porCodigo: true);
        }
        if (mb_strlen($codigo) > 45) {
            throw new FilaInvalida('El código tiene más de 45 caracteres.', porCodigo: true);
        }
        if (isset($this->vistos[$codigo])) {
            $this->totales['codigos_repetidos']++;

            throw new FilaInvalida("El código está repetido: ya salió en la fila {$this->vistos[$codigo]}.", porCodigo: true);
        }

        $this->vistos[$codigo] = $numero;
        $idAntiguo = ctype_digit((string) $dato('id')) ? (int) $dato('id') : null;
        $sku = $this->buscar($codigo, $idAntiguo, (int) ($this->correcciones[$numero]['sku_id'] ?? 0));
        $nombre = $dato('nombre') === null ? null : Str::squish($dato('nombre'));
        $precio = $this->numero($fila, 'pvp', 'pvp');
        $sinIva = $precio === null ? $this->numero($fila, 'precio_sin_iva', 'precio') : null;
        // En la tabla antigua, un 0 es un precio que nunca se llenó.
        $precioAntiguo = $precio === null && $sinIva === null ? ($this->numero($fila, 'precio_antiguo', 'pvp_sku_base') ?: null) : null;

        if (! $sku->exists && $nombre === null) {
            throw new FilaInvalida('No tiene nombre.');
        }
        if (mb_strlen((string) $nombre) > 255) {
            throw new FilaInvalida('El nombre tiene más de 255 caracteres.');
        }

        $categoria = $this->categoria($numero, $codigo, $fila);
        $presentacion = $this->presentacion($numero, $codigo, $fila);
        $precioPor = $this->precioPor($fila) ?? ($precioAntiguo === null ? null : PrecioPor::Unidad);
        $contenido = $this->numero($fila, 'contenido', 'contenido');

        $actual = $presentacion ?? $sku->presentacion;
        $conservaContenido = $sku->contenido !== null && $actual === $sku->presentacion;

        if ($contenido === null && ! $conservaContenido && $precioPor !== null && $precioPor !== PrecioPor::Unidad) {
            $contenido = $actual === null ? null : PesoSku::contenido($actual);

            if ($contenido === null) {
                throw new FilaInvalida("El precio es por {$precioPor->value}, pero no se sabe cuánto trae el envase: falta el contenido o la presentación.");
            }
        }
        if (! $sku->exists && $categoria === null) {
            $this->aviso($numero, $codigo, 'Quedó sin categoría.');
        }

        $iva = $this->iva($numero, $codigo, $fila);

        if ($sinIva !== null) {
            $precio = round($sinIva * ($iva ?? $sku->iva)->factor(), 3);
        }

        return [$sku, array_filter([
            'legacy_id' => $idAntiguo,
            'codigo' => $codigo,
            'nombre' => $nombre,
            'descripcion' => $dato('descripcion'),
            'categoria' => $categoria,
            'presentacion' => $presentacion,
            'marca' => Catalogo::normalizar('marca', $dato('marca') ?? $this->texto($numero, $codigo, $fila, 'marca_id', 'marca', 'marca')),
            'caracteristicas' => $this->caracteristicas($dato('caracteristicas')),
            'grupo' => Catalogo::normalizar('grupo', $dato('grupo') ?? $this->texto($numero, $codigo, $fila, 'grupo_sku_id', 'grupo_sku', 'nombre_grupo')),
            'estado' => $this->estado($numero, $codigo, $fila),
            'pvp' => $precio ?? $precioAntiguo,
            'precio_por' => $precioPor,
            'contenido' => $contenido,
            'iva' => $iva,
            'peso_kg' => $this->peso($numero, $codigo, $fila),
            'factor_flete' => $this->factorFlete($fila),
            'foto_archivo' => $dato('foto') === null ? null : basename($dato('foto')),
        ], fn (mixed $valor): bool => $valor !== null)];
    }

    /**
     * Null si la fila no trae: conserva las que tenga.
     *
     * @return ?list<array{nombre: string, valor: string}>
     */
    private function caracteristicas(?string $texto): ?array
    {
        if ($texto === null) {
            return null;
        }

        $this->caracteristicasConocidas ??= Caracteristicas::conocidas();

        return Caracteristicas::normalizar(Caracteristicas::desdeTexto($texto), $this->caracteristicasConocidas);
    }

    /** @param  int  $corregido  SKU guardado al que se le cambia el código desde el Excel de observaciones; 0 si no aplica */
    private function buscar(string $codigo, ?int $idAntiguo, int $corregido = 0): Sku
    {
        $porId = $idAntiguo === null ? null : Sku::query()->where('legacy_id', $idAntiguo)->first();
        $porCodigo = Sku::query()->where('codigo', $codigo)->first();

        if ($porCodigo !== null && ($porId === null ? $idAntiguo !== null && $porCodigo->legacy_id !== null : ! $porId->is($porCodigo))) {
            throw new FilaInvalida("El código ya es de otro SKU: \"{$porCodigo->nombre}\".", porCodigo: true);
        }

        return $porId ?? $porCodigo ?? ($corregido === 0 ? null : Sku::query()->find($corregido)) ?? new Sku;
    }

    /**
     * Categoría por su nombre o por su id antiguo.
     *
     * @param  array<string, mixed>  $fila
     */
    private function categoria(int|string $numero, string $codigo, array $fila): ?string
    {
        $nombre = $this->dato($fila, 'categoria');

        if ($nombre !== null) {
            return $this->nombreDeCatalogo('categoria', $nombre);
        }

        $id = $this->limpio($fila['categoria_id'] ?? null);
        $slug = $id === null ? null : Categoria::query()->where('legacy_id', $id)->value('slug');

        // La misma categoría puede estar registrada aquí con otro id: entonces manda el nombre.
        if ($slug === null && ($nombre = $this->limpio(($this->catalogos['categoria_productos'] ?? null)?->get((string) $id)['categoria'] ?? null)) !== null) {
            return $this->nombreDeCatalogo('categoria', $nombre);
        }
        if ($id !== null && $slug === null) {
            $this->idDesconocido($numero, $codigo, 'categoria_productos', "categoria_id {$id}");
        }

        return $slug;
    }

    /**
     * Presentación por su nombre o, si no viene, por la subcategoría antigua cuando es un tamaño.
     *
     * @param  array<string, mixed>  $fila
     */
    private function presentacion(int|string $numero, string $codigo, array $fila): ?string
    {
        $nombre = $this->dato($fila, 'presentacion');

        if ($nombre !== null) {
            return $this->nombreDeCatalogo('presentacion', $nombre);
        }

        $id = $this->limpio($fila['subcategoria_id'] ?? null);
        $slug = $id === null ? null : Presentacion::query()->where('legacy_id', $id)->value('slug');

        if ($slug !== null) {
            return $slug;
        }

        $antigua = $this->subcategoria($fila);

        if ($antigua !== null && PesoSku::desdeTexto($antigua) !== null) {
            return $this->nombreDeCatalogo('presentacion', $antigua);
        }
        if ($antigua === null && $id !== null) {
            $this->idDesconocido($numero, $codigo, 'subcategoria_productos', "subcategoria_id {$id}");
        }

        return null;
    }

    /**
     * Nombre de la subcategoría antigua de la fila.
     *
     * @param  array<string, mixed>  $fila
     */
    private function subcategoria(array $fila): ?string
    {
        $id = (string) $this->limpio($fila['subcategoria_id'] ?? null);

        return $this->limpio($fila['subcategoria'] ?? null)
            ?? $this->limpio(($this->catalogos['subcategoria_productos'] ?? null)?->get($id)['subcategoria'] ?? null)
            ?? config('legacy.subcategorias_sin_tamano')[$id] ?? null;
    }

    /**
     * La subcategoría antigua, si no era un tamaño sino una forma de agrupar: pasa a ser una etiqueta.
     *
     * @param  array<string, mixed>  $fila
     */
    private function subcategoriaSinTamano(array $fila): ?string
    {
        $antigua = $this->subcategoria($fila);
        $id = $this->limpio($fila['subcategoria_id'] ?? null);
        $esPresentacion = $id !== null && Presentacion::query()->where('legacy_id', $id)->exists();

        return $antigua === null || $esPresentacion || PesoSku::desdeTexto($antigua) !== null ? null : Str::limit($antigua, Etiqueta::LARGO_MAXIMO, '');
    }

    /**
     * Etiquetas de la fila, separadas por coma, punto y coma o barra. Null si no trae: conserva las que tenga.
     *
     * @param  array<string, mixed>  $fila
     * @return ?list<string>
     */
    private function etiquetas(array $fila): ?array
    {
        $texto = $this->dato($fila, 'etiquetas');

        if ($texto === null) {
            return null;
        }

        $etiquetas = preg_split('/\s*[,;|]\s*/', $texto, flags: PREG_SPLIT_NO_EMPTY);

        foreach ($etiquetas as $etiqueta) {
            if (mb_strlen($etiqueta) > Etiqueta::LARGO_MAXIMO) {
                throw new FilaInvalida('Una etiqueta tiene más de '.Etiqueta::LARGO_MAXIMO.' caracteres.');
            }
        }

        return $etiquetas;
    }

    private function nombreDeCatalogo(string $columna, string $nombre): string
    {
        if (mb_strlen($nombre) > 100 || Catalogo::slug($nombre) === '') {
            throw new FilaInvalida("El texto de {$columna} no es válido: debe tener letras o números y hasta 100 caracteres.");
        }

        return Catalogo::normalizar($columna, $nombre);
    }

    /**
     * Texto de una tabla antigua a partir de su id.
     *
     * @param  array<string, mixed>  $fila
     */
    private function texto(int|string $numero, string $codigo, array $fila, string $columnaId, string $tabla, string $columna): ?string
    {
        $id = $this->limpio($fila[$columnaId] ?? null);

        if ($id === null) {
            return null;
        }

        $texto = $this->limpio(($this->catalogos[$tabla] ?? null)?->get($id)[$columna] ?? null);

        if ($texto === null) {
            $this->idDesconocido($numero, $codigo, $tabla, "{$columnaId} {$id}");
        }

        return $texto;
    }

    /** @param  array<string, mixed>  $fila */
    private function peso(int|string $numero, string $codigo, array $fila): ?float
    {
        $peso = $this->numero($fila, 'peso_kg', 'peso');

        if ($peso === null && ($multiplo = $this->texto($numero, $codigo, $fila, 'peso_id', 'peso_sku', 'multiplo')) !== null) {
            $peso = $this->aNumero($multiplo);
        }

        return $peso > 0 ? $peso : null;
    }

    /**
     * Null si la fila no lo trae. El 0 sí cuenta: es un SKU que no paga flete.
     *
     * @param  array<string, mixed>  $fila
     */
    private function factorFlete(array $fila): ?float
    {
        $factor = $this->numero($fila, 'factor_flete', 'factor de flete');

        if ($factor > Sku::FACTOR_FLETE_MAXIMO) {
            throw new FilaInvalida('El factor de flete no puede pasar de '.Sku::FACTOR_FLETE_MAXIMO.'.');
        }

        return $factor;
    }

    /** @param  array<string, mixed>  $fila */
    private function estado(int|string $numero, string $codigo, array $fila): ?EstadoSku
    {
        $id = $this->limpio($fila['status_producto_id'] ?? null);
        $texto = $this->dato($fila, 'estado') ?? $this->limpio(($this->catalogos['status_producto'] ?? null)?->get((string) $id)['status'] ?? null);

        // Sin la tabla de estados solo se sabe que 1 es activo: así lo filtraba el extranet antiguo.
        if ($texto === null) {
            return $id === null ? null : ($id === '1' ? EstadoSku::Activo : EstadoSku::Inactivo);
        }

        $estado = EstadoSku::tryFrom(Str::slug($texto));

        if ($estado === null) {
            $this->aviso($numero, $codigo, "Estado \"{$texto}\" no reconocido: queda inactivo.");
        }

        return $estado ?? EstadoSku::Inactivo;
    }

    /** @param  array<string, mixed>  $fila */
    private function iva(int|string $numero, string $codigo, array $fila): ?TarifaIva
    {
        $texto = $this->dato($fila, 'iva');

        if ($texto === null) {
            return null;
        }
        if (($tarifa = TarifaIva::tryFrom(Str::lower($texto))) !== null) {
            return $tarifa;
        }

        $iva = $this->aNumero($texto);

        if ($iva === 0.0) {
            return TarifaIva::Cero;
        }
        if (! in_array($iva, [(float) config('skus.iva_general'), ...config('legacy.iva_general')], true)) {
            $this->aviso($numero, $codigo, "IVA \"{$texto}\" no reconocido: queda con la tarifa general.");
        }

        return TarifaIva::General;
    }

    /**
     * Si no se dice, el precio es por unidad.
     *
     * @param  array<string, mixed>  $fila
     */
    private function precioPor(array $fila): ?PrecioPor
    {
        $texto = $this->dato($fila, 'precio_por');

        if ($texto === null) {
            return null;
        }

        return PrecioPor::tryFrom(Str::lower($texto)) ?? throw new FilaInvalida("precio_por dice \"{$texto}\": debe ser unidad, kilo o litro.");
    }

    private function copiarFoto(int|string $numero, Sku $sku, ?string $nombre): bool
    {
        if ($this->carpetaFotos === null || $nombre === null) {
            return false;
        }

        $ruta = rtrim($this->carpetaFotos, '/').'/'.basename($nombre);

        if (! Sku::esFoto($ruta)) {
            $this->aviso($numero, $sku->codigo, "No se encontró la foto \"{$nombre}\" o no es JPG, PNG o WEBP.");

            return false;
        }

        $this->totales['fotos_copiadas']++;

        if (! $this->copiarFotos) {
            return false;
        }

        $anterior = $sku->foto;
        $sku->ponerFoto($ruta);

        return $sku->foto !== $anterior;
    }

    /** @param  array<string, mixed>  $fila */
    private function dato(array $fila, string $campo): ?string
    {
        foreach (self::COLUMNAS[$campo] as $columna) {
            if (($valor = $this->limpio($fila[$columna] ?? null)) !== null) {
                return $valor;
            }
        }

        return null;
    }

    /** Los programas de base de datos exportan los nulos como "NULL". */
    private function limpio(mixed $valor): ?string
    {
        $texto = trim((string) $valor);

        return $texto === '' || strtoupper($texto) === 'NULL' ? null : $texto;
    }

    /** @param  array<string, mixed>  $fila */
    private function numero(array $fila, string $campo, string $etiqueta): ?float
    {
        $texto = $this->dato($fila, $campo);

        if ($texto === null) {
            return null;
        }

        $numero = $this->aNumero($texto);

        if ($numero === null || $numero < 0 || $numero > 9999999) {
            throw new FilaInvalida("El valor de {$etiqueta} no es un número válido: \"{$texto}\".");
        }

        return $numero;
    }

    /** Acepta "$ 12,50", "12.50" y "15 %". Null si no se entiende, por ejemplo "1.234,50". */
    private function aNumero(string $texto): ?float
    {
        $texto = str_replace(['$', '%', ' '], '', $texto);

        if (! str_contains($texto, '.')) {
            $texto = preg_replace('/^(-?\d*),(\d+)$/', '$1.$2', $texto);
        }

        return is_numeric($texto) ? (float) $texto : null;
    }

    /** Si la tabla no se cargó, se avisa una sola vez por tabla y no en cada fila. */
    private function idDesconocido(int|string $numero, string $codigo, string $tabla, string $dato): void
    {
        if (($this->catalogos[$tabla] ?? null) === null) {
            $this->tablasQueFaltan[$tabla] = ($this->tablasQueFaltan[$tabla] ?? 0) + 1;

            return;
        }

        $this->aviso($numero, $codigo, "{$dato} no está en la tabla {$tabla}.");
    }

    private function aviso(int|string $numero, string $codigo, string $motivo): void
    {
        $this->avisos[] = [$numero, $codigo, $motivo];
    }
}
