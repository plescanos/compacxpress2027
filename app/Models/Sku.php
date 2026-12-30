<?php

namespace App\Models;

use App\Enums\EstadoSku;
use App\Enums\PrecioPor;
use App\Enums\TarifaIva;
use App\Support\Caracteristicas;
use App\Support\Catalogo;
use App\Support\Mayusculas;
use App\Support\PesoSku;
use Database\Factories\SkuFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Http\File;
use Illuminate\Support\Collection as Lista;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Lo que se vende, sea un solo producto o varios juntos.
 *
 * El precio y el peso se leen siempre con precioConIva(), precioSinIva() y peso(), nunca de las columnas:
 * si el precio es por kilo o litro, depende del contenido.
 *
 * @property string $codigo
 * @property string $nombre
 * @property EstadoSku $estado
 * @property ?string $pvp con IVA incluido
 * @property PrecioPor $precio_por
 * @property ?string $contenido
 * @property TarifaIva $iva
 * @property ?string $peso_kg
 * @property string $factor_flete multiplica el flete: 0 no paga, 1 normal. Es el inicial: una lista o un cliente pueden tener otro (Cliente::factorFlete())
 * @property ?string $foto
 * @property ?string $foto_archivo nombre del archivo que trajo la carga
 * @property ?list<array{nombre: string, valor: string}> $caracteristicas
 */
#[Fillable([
    'codigo', 'nombre', 'descripcion', 'estado', 'categoria', 'presentacion', 'marca', 'grupo', 'caracteristicas',
    'pvp', 'precio_por', 'contenido', 'iva', 'peso_kg', 'factor_flete', 'foto', 'foto_archivo', 'legacy_id',
])]
class Sku extends Model
{
    /** @use HasFactory<SkuFactory> */
    use HasFactory;

    /** Disco de las fotos (storage/app/public). */
    public const DISCO_FOTOS = 'public';

    /** El mayor factor de flete que cabe en la columna. */
    public const FACTOR_FLETE_MAXIMO = 999.999;

    protected $table = 'skus';

    protected $attributes = [
        'estado' => 'activo',
        'precio_por' => 'unidad',
        'iva' => 'general',
        'factor_flete' => 1,
    ];

    protected function casts(): array
    {
        return [
            'estado' => EstadoSku::class,
            'precio_por' => PrecioPor::class,
            'iva' => TarifaIva::class,
            'pvp' => 'decimal:3',
            'contenido' => 'decimal:3',
            'peso_kg' => 'decimal:3',
            'factor_flete' => 'decimal:3',
            'caracteristicas' => 'json:unicode',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Sku $sku): void {
            if ($sku->precio_por === PrecioPor::Unidad) {
                $sku->contenido = null;
            }
            foreach (Catalogo::COLUMNAS as $columna) {
                if ($sku->isDirty($columna)) {
                    $sku->{$columna} = Catalogo::registrar($columna, $sku->{$columna});
                }
            }
            if ($sku->isDirty('caracteristicas')) {
                $conocidas = Caracteristicas::conocidas();
                $sku->caracteristicas = Caracteristicas::normalizar($sku->caracteristicas, $conocidas) ?: null;
            }
        });

        static::updated(function (Sku $sku): void {
            $anterior = $sku->getOriginal('foto');

            if ($sku->wasChanged('foto') && filled($anterior)) {
                Storage::disk(self::DISCO_FOTOS)->delete($anterior);
            }
        });
    }

    protected function codigo(): Attribute
    {
        return Attribute::set(fn (?string $value): ?string => self::normalizarCodigo($value));
    }

    protected function nombre(): Attribute
    {
        return Attribute::set(fn (?string $value): ?string => Mayusculas::texto($value));
    }

    /** Mayúsculas y sin espacios de más: "ab-10 " y "AB-10" son el mismo código. */
    public static function normalizarCodigo(?string $codigo): ?string
    {
        $limpio = Str::upper(Str::squish((string) $codigo));

        return $limpio === '' ? null : $limpio;
    }

    /**
     * El siguiente código libre: AB-09 → AB-10; si no termina en número, DS-GAL → DS-GAL-2.
     *
     * @param  list<string>  $ocupados  otros códigos que tampoco se pueden usar
     */
    public static function siguienteCodigo(string $codigo, array $ocupados = []): string
    {
        $codigo = (string) self::normalizarCodigo($codigo);
        [$base, $numero, $cifras] = preg_match('/^(.*?)(\d{1,9})$/u', $codigo, $partes)
            ? [$partes[1], (int) $partes[2], strlen($partes[2])]
            : [$codigo.'-', 1, 1];

        do {
            $siguiente = $base.str_pad((string) ++$numero, $cifras, '0', STR_PAD_LEFT);
        } while (in_array($siguiente, $ocupados, true) || self::query()->where('codigo', $siguiente)->exists());

        return $siguiente;
    }

    /**
     * Los otros SKU con el mismo nombre, sin contar mayúsculas ni tildes.
     *
     * @return Collection<int, self>
     */
    public static function conNombre(?string $nombre, ?self $excepto = null): Collection
    {
        $clave = Catalogo::slug((string) $nombre);

        if ($clave === '') {
            return new Collection;
        }

        $ids = self::query()
            ->when($excepto, fn (Builder $query, self $sku): Builder => $query->whereKeyNot($sku->getKey()))
            ->pluck('nombre', 'id')
            ->filter(fn (string $otro): bool => Catalogo::slug($otro) === $clave)
            ->keys();

        return self::query()->findMany($ids);
    }

    /** Categoría con su nombre, orden y color; `categoria` es solo el slug. */
    public function datosCategoria(): BelongsTo
    {
        return $this->belongsTo(Categoria::class, 'categoria', 'slug');
    }

    /** Presentación con su nombre y contenido; `presentacion` es solo el slug. */
    public function datosPresentacion(): BelongsTo
    {
        return $this->belongsTo(Presentacion::class, 'presentacion', 'slug');
    }

    public function etiquetas(): BelongsToMany
    {
        return $this->belongsToMany(Etiqueta::class, 'etiqueta_sku', 'sku_id', 'etiqueta', 'id', 'slug')->orderBy('nombre');
    }

    public function listasProductos(): BelongsToMany
    {
        return $this->belongsToMany(ListaProducto::class, 'lista_producto_sku')->withPivot('factor_flete')->withTimestamps();
    }

    /**
     * Deja solo estas etiquetas o, con $conservar, las suma a las que tiene. Crea las que falten.
     *
     * @param  iterable<string>  $textos
     * @return bool si cambió algo
     */
    public function etiquetar(iterable $textos, bool $conservar = false): bool
    {
        $cambios = $this->etiquetas()->sync(Etiqueta::registrar($textos), detaching: ! $conservar);
        $this->unsetRelation('etiquetas');

        return $cambios['attached'] !== [] || $cambios['detached'] !== [];
    }

    /** SKU con esta etiqueta, por su slug o su nombre. */
    public function scopeConEtiqueta(Builder $query, string $etiqueta): Builder
    {
        return $query->whereHas('etiquetas', fn (Builder $etiquetas): Builder => $etiquetas->where('slug', Catalogo::slug($etiqueta)));
    }

    /**
     * SKU con alguna característica que cumple la condición.
     *
     * @param  callable(string): bool  $cumple  recibe el texto "Tapa: Con dispensador"
     */
    public function scopeConCaracteristica(Builder $query, callable $cumple): Builder
    {
        // Se comparan los textos guardados completos: así no depende de cómo busca cada base dentro de un JSON.
        $guardados = self::query()->toBase()->whereNotNull('caracteristicas')->distinct()->pluck('caracteristicas')
            ->filter(fn (string $json): bool => self::textosDeCaracteristicas(json_decode($json, true))->contains($cumple));

        return $query->whereIn('caracteristicas', $guardados);
    }

    /**
     * @param  ?list<array{nombre: string, valor: string}>  $pares
     * @return Lista<int, string> "Tapa: Con dispensador"
     */
    public static function textosDeCaracteristicas(?array $pares): Lista
    {
        return collect($pares)->map(fn (array $par): string => Caracteristicas::texto([$par]));
    }

    public function scopeActivos(Builder $query): Builder
    {
        return $query->where('estado', EstadoSku::Activo);
    }

    /** Como en un catálogo: por el orden de su categoría, luego el de su presentación y luego por nombre. */
    public function scopeOrdenados(Builder $query, string $direccion = 'asc'): Builder
    {
        return $query
            ->orderByRaw('categoria is null')
            ->orderBy(Categoria::query()->select('orden')->whereColumn('slug', 'skus.categoria'), $direccion)
            ->orderByRaw('presentacion is null')
            ->orderBy(Presentacion::query()->select('orden')->whereColumn('slug', 'skus.presentacion'))
            ->orderBy('nombre');
    }

    /** PVP de una unidad del SKU, con IVA incluido. Null si falta un dato para calcularlo. */
    public function precioConIva(): ?float
    {
        if ($this->pvp === null) {
            return null;
        }
        if ($this->precio_por === PrecioPor::Unidad) {
            return (float) $this->pvp;
        }

        return $this->contenido === null ? null : round((float) $this->pvp * (float) $this->contenido, 3);
    }

    /** El mismo precio con el IVA desagregado. */
    public function precioSinIva(): ?float
    {
        $precio = $this->precioConIva();

        return $precio === null ? null : round($precio / $this->iva->factor(), 3);
    }

    /** Volumen de una unidad del SKU, por el que se multiplica el flete por kilo: 1 hasta un galón. Null si no se conoce. */
    public function peso(): ?float
    {
        return PesoSku::volumen($this->peso_kg === null ? null : (float) $this->peso_kg);
    }

    /** Según su factor inicial. Para un cliente use Cliente::factorFlete(). */
    public function pagaFlete(): bool
    {
        return (float) $this->factor_flete > 0;
    }

    /** Null si no tiene foto o el archivo no está. */
    public function urlFoto(): ?string
    {
        return filled($this->foto) && $this->fotoFaltante() === null ? Storage::disk(self::DISCO_FOTOS)->url($this->foto) : null;
    }

    /** Nombre del archivo de foto que le corresponde, si la foto no está en el disco. */
    public function fotoFaltante(): ?string
    {
        if (filled($this->foto) && Storage::disk(self::DISCO_FOTOS)->exists($this->foto)) {
            return null;
        }

        return $this->foto_archivo ?? (filled($this->foto) ? basename($this->foto) : null);
    }

    public static function esFoto(string $ruta): bool
    {
        return is_file($ruta) && in_array(mime_content_type($ruta), ['image/jpeg', 'image/png', 'image/webp'], true);
    }

    /** Copia el archivo como foto del SKU. El original no cambia. */
    public function ponerFoto(string $ruta): bool
    {
        if (! self::esFoto($ruta)) {
            return false;
        }

        $nombre = "importado-{$this->id}.".Str::lower(pathinfo($ruta, PATHINFO_EXTENSION));
        Storage::disk(self::DISCO_FOTOS)->putFileAs('skus', new File($ruta), $nombre);

        return $this->update(['foto' => "skus/{$nombre}"]);
    }
}
