<?php

namespace App\Models;

use App\Enums\EstadoLista;
use App\Enums\ExcepcionProducto;
use App\Enums\UserType;
use App\Support\Codigo;
use Database\Factories\ClienteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Datos comerciales de un cliente. Cada usuario de tipo cliente tiene exactamente uno,
 * que se crea solo al guardar el usuario (ver User::booted).
 *
 * @property ?string $codigo
 * @property ?string $nombre_comercial
 * @property ?int $asesor_id
 * @property ?int $lista_producto_id
 * @property-read ?ListaProducto $listaProducto
 * @property-read User $user
 * @property-read ?User $asesor
 */
#[Fillable([
    'codigo', 'nombre_comercial', 'ruc', 'direccion', 'telefono', 'referencia', 'notas', 'asesor_id',
    'orden_minima', 'cupo_mensual', 'flete_por_kilo', 'limite_credito', 'plazo_pago_dias', 'lista_producto_id',
])]
class Cliente extends Model
{
    /** @use HasFactory<ClienteFactory> */
    use HasFactory;

    protected $table = 'clientes';

    /** @var ?Collection<int, object{excepcion: ?string, factor_flete: string|float|null}> excepciones ya leídas, por id del SKU */
    private ?Collection $excepcionesLeidas = null;

    /** @var ?Collection<int, string|float> factores propios de su lista ya leídos, por id del SKU */
    private ?Collection $factoresDeLista = null;

    protected function casts(): array
    {
        return [
            'orden_minima' => 'integer',
            'cupo_mensual' => 'integer',
            'flete_por_kilo' => 'decimal:3',
            'limite_credito' => 'decimal:2',
            'plazo_pago_dias' => 'integer',
        ];
    }

    protected function codigo(): Attribute
    {
        return Attribute::set(fn (?string $value): ?string => Codigo::normalizar($value));
    }

    /** Usuario con el que el cliente entra al portal. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function asesor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'asesor_id');
    }

    /** Productos que comparte con otros clientes. Los que de verdad tiene los da productos(). */
    public function listaProducto(): BelongsTo
    {
        return $this->belongsTo(ListaProducto::class);
    }

    /** SKU en los que se aparta de su lista: agregados, quitados o con otro factor de flete. */
    public function excepciones(): BelongsToMany
    {
        return $this->belongsToMany(Sku::class, 'cliente_sku')->withPivot(['excepcion', 'factor_flete'])->withTimestamps();
    }

    /**
     * SKU activos que se le venden: los de su lista, menos los quitados, más los agregados solo a él.
     *
     * @return Builder<Sku>
     */
    public function productos(): Builder
    {
        $conExcepcion = fn (ExcepcionProducto $excepcion): BelongsToMany => $this->excepciones()->wherePivot('excepcion', $excepcion->value)->select('skus.id');

        return Sku::query()->activos()->where(fn (Builder $query): Builder => $query
            ->where(fn (Builder $query): Builder => $query
                ->whereIn('skus.id', $this->skusDeLista())
                ->whereNotIn('skus.id', $conExcepcion(ExcepcionProducto::Quitado)))
            ->orWhereIn('skus.id', $conExcepcion(ExcepcionProducto::Agregado)));
    }

    /** El que se aplica a sus precios: el suyo; si no tiene, el de su lista; y si tampoco, el del SKU. */
    public function factorFlete(Sku $sku): float
    {
        $this->factoresDeLista ??= DB::table('lista_producto_sku')->where('lista_producto_id', $this->lista_producto_id)
            ->whereNotNull('factor_flete')->pluck('factor_flete', 'sku_id');

        return $this->factorPropio($sku) ?? (float) ($this->factoresDeLista->get($sku->getKey()) ?? $sku->factor_flete);
    }

    /** Null si usa el de su lista o el del SKU. */
    public function factorPropio(Sku $sku): ?float
    {
        $factor = $this->leerExcepciones()->get($sku->getKey())?->factor_flete;

        return $factor === null ? null : (float) $factor;
    }

    public function excepcion(Sku $sku): ?ExcepcionProducto
    {
        return ExcepcionProducto::tryFrom((string) $this->leerExcepciones()->get($sku->getKey())?->excepcion);
    }

    /**
     * Le da estos SKU solo a él. Uno que se le había quitado vuelve a ser el de su lista.
     *
     * @param  list<int>  $ids
     */
    public function agregarProductos(array $ids): void
    {
        $deLista = $this->skusDeLista()->whereIn('sku_id', $ids)->pluck('sku_id')->all();

        $this->cambiarExcepciones(function () use ($ids, $deLista): void {
            $this->excepciones()->wherePivot('excepcion', ExcepcionProducto::Quitado->value)->detach($deLista);
            $this->excepciones()->syncWithoutDetaching(array_fill_keys(array_diff($ids, $deLista), ['excepcion' => ExcepcionProducto::Agregado->value]));
        });
    }

    /**
     * Le quita estos SKU solo a él, junto con su factor propio.
     *
     * @param  list<int>  $ids
     */
    public function quitarProductos(array $ids): void
    {
        $deLista = $this->skusDeLista()->whereIn('sku_id', $ids)->pluck('sku_id')->all();

        $this->cambiarExcepciones(function () use ($ids, $deLista): void {
            $this->excepciones()->detach($ids);
            $this->excepciones()->attach(array_fill_keys($deLista, ['excepcion' => ExcepcionProducto::Quitado->value]));
        });
    }

    /**
     * Factor de flete de estos SKU solo para él. Con null vuelven al de su lista.
     *
     * @param  list<int>  $ids
     */
    public function ponerFactor(array $ids, ?float $factor): void
    {
        $this->cambiarExcepciones(function () use ($ids, $factor): void {
            $this->excepciones()->syncWithoutDetaching(array_fill_keys($ids, ['factor_flete' => $factor]));
            // Sin factor y sin haberse agregado ni quitado, ya no es una excepción.
            $this->excepciones()->newPivotQuery()->whereNull('factor_flete')->whereNull('excepcion')->delete();
        });
    }

    /** Ids de los SKU de su lista. Una lista inactiva no da productos. */
    private function skusDeLista(): QueryBuilder
    {
        return DB::table('lista_producto_sku')
            ->join('listas_productos', 'listas_productos.id', '=', 'lista_producto_sku.lista_producto_id')
            ->where('listas_productos.id', $this->lista_producto_id)
            ->where('listas_productos.estado', EstadoLista::Activa->value)
            ->select('lista_producto_sku.sku_id');
    }

    /** Se leen una sola vez, porque una tabla de precios las pide por cada fila. */
    private function leerExcepciones(): Collection
    {
        return $this->excepcionesLeidas ??= DB::table('cliente_sku')->where('cliente_id', $this->getKey())->get(['sku_id', 'excepcion', 'factor_flete'])->keyBy('sku_id');
    }

    /** @param  callable(): void  $cambio */
    private function cambiarExcepciones(callable $cambio): void
    {
        DB::transaction($cambio);
        $this->excepcionesLeidas = null;
    }

    /** Nombre para mostrar: el comercial o, si falta, el del usuario. */
    public function nombre(): string
    {
        return $this->nombre_comercial ?: $this->user->name;
    }

    /** Deja fuera a quien fue cliente y hoy es usuario de empresa: sus datos se conservan, pero no se lista. */
    public function scopeVigentes(Builder $query): Builder
    {
        return $query->whereHas('user', fn (Builder $query): Builder => $query->where('tipo_usuario', UserType::Cliente));
    }
}
