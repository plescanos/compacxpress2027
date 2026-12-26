<?php

namespace App\Models;

use App\Enums\EstadoSku;
use App\Enums\PrecioKit;
use App\Enums\PrecioPor;
use App\Enums\TarifaIva;
use App\Enums\TipoSku;
use App\Support\Catalogo;
use Database\Factories\SkuFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Lo que se vende: un producto o un kit de varios.
 *
 * El precio y el peso se leen siempre con precio(), precioConIva() y peso(), nunca de las columnas:
 * en un kit salen de sus componentes y, si el precio es por kilo o litro, dependen del contenido.
 *
 * @property string $codigo
 * @property string $nombre
 * @property TipoSku $tipo
 * @property EstadoSku $estado
 * @property ?string $precio_base
 * @property PrecioPor $precio_por
 * @property ?string $contenido
 * @property ?PrecioKit $precio_kit
 * @property TarifaIva $iva
 * @property ?string $peso_kg
 * @property ?string $foto
 */
#[Fillable([
    'codigo', 'nombre', 'descripcion', 'tipo', 'estado', 'categoria', 'presentacion', 'marca', 'grupo',
    'precio_base', 'precio_por', 'contenido', 'precio_kit', 'iva', 'pvp_base', 'peso_kg', 'foto', 'legacy_id',
])]
class Sku extends Model
{
    /** @use HasFactory<SkuFactory> */
    use HasFactory;

    /** Disco de las fotos (storage/app/public). */
    public const DISCO_FOTOS = 'public';

    protected $table = 'skus';

    protected $attributes = [
        'tipo' => 'simple',
        'estado' => 'activo',
        'precio_por' => 'unidad',
        'iva' => 'general',
    ];

    protected function casts(): array
    {
        return [
            'tipo' => TipoSku::class,
            'estado' => EstadoSku::class,
            'precio_por' => PrecioPor::class,
            'precio_kit' => PrecioKit::class,
            'iva' => TarifaIva::class,
            'precio_base' => 'decimal:3',
            'contenido' => 'decimal:3',
            'pvp_base' => 'decimal:3',
            'peso_kg' => 'decimal:3',
        ];
    }

    protected static function booted(): void
    {
        // Deja vacío lo que no corresponde al tipo, para que no quede un dato viejo que confunda.
        static::saving(function (Sku $sku): void {
            if ($sku->esKit()) {
                $sku->precio_kit ??= PrecioKit::Suma;
                $sku->precio_por = PrecioPor::Unidad;
                $sku->peso_kg = null;
            } else {
                $sku->precio_kit = null;
            }
            if ($sku->sumaComponentes()) {
                $sku->precio_base = null;
            }
            if ($sku->precio_por === PrecioPor::Unidad) {
                $sku->contenido = null;
            }
            foreach (Catalogo::COLUMNAS as $columna) {
                if ($sku->isDirty($columna)) {
                    $sku->{$columna} = Catalogo::registrar($columna, $sku->{$columna});
                }
            }
        });

        static::saved(function (Sku $sku): void {
            if (! $sku->esKit()) {
                $sku->componentes()->delete();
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

    /** Mayúsculas y sin espacios de más: "ab-10 " y "AB-10" son el mismo código. */
    public static function normalizarCodigo(?string $codigo): ?string
    {
        $limpio = Str::upper(Str::squish((string) $codigo));

        return $limpio === '' ? null : $limpio;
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

    /** SKU que contiene el kit, con su cantidad. */
    public function componentes(): HasMany
    {
        return $this->hasMany(SkuComponente::class, 'kit_id');
    }

    /** Kits que contienen este SKU. */
    public function kits(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'sku_componentes', 'componente_id', 'kit_id')->withPivot('cantidad');
    }

    public function scopeActivos(Builder $query): Builder
    {
        return $query->where('estado', EstadoSku::Activo);
    }

    public function esKit(): bool
    {
        return $this->tipo === TipoSku::Kit;
    }

    public function sumaComponentes(): bool
    {
        return $this->esKit() && $this->precio_kit !== PrecioKit::Propio;
    }

    /** Precio de una unidad del SKU, sin IVA. Null si falta un dato para calcularlo. */
    public function precio(): ?float
    {
        if ($this->sumaComponentes()) {
            return $this->sumar(fn (Sku $sku): ?float => $sku->precio());
        }
        if ($this->precio_base === null) {
            return null;
        }
        if ($this->precio_por === PrecioPor::Unidad) {
            return (float) $this->precio_base;
        }

        return $this->contenido === null ? null : round((float) $this->precio_base * (float) $this->contenido, 3);
    }

    /** En un kit que suma, cada componente aporta con su propia tarifa de IVA. */
    public function precioConIva(): ?float
    {
        if ($this->sumaComponentes()) {
            return $this->sumar(fn (Sku $sku): ?float => $sku->precioConIva());
        }

        $precio = $this->precio();

        return $precio === null ? null : round($precio * (1 + $this->iva->porcentaje() / 100), 3);
    }

    /** Kilos de una unidad del SKU, para calcular el flete. Null si falta el peso de algo. */
    public function peso(): ?float
    {
        if ($this->esKit()) {
            return $this->sumar(fn (Sku $sku): ?float => $sku->peso());
        }

        return $this->peso_kg === null ? null : (float) $this->peso_kg;
    }

    /** Lo que costarían los componentes por separado, sin IVA. */
    public function precioPorSeparado(): ?float
    {
        return $this->sumar(fn (Sku $sku): ?float => $sku->precio());
    }

    /** @param  callable(Sku): ?float  $valor */
    private function sumar(callable $valor): ?float
    {
        if ($this->componentes->isEmpty()) {
            return null;
        }

        $total = 0.0;

        foreach ($this->componentes as $linea) {
            $unitario = $linea->componente === null ? null : $valor($linea->componente);

            if ($unitario === null) {
                return null;
            }

            $total += $unitario * $linea->cantidad;
        }

        return round($total, 3);
    }
}
