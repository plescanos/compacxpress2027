<?php

namespace App\Models;

use App\Enums\ClientType;
use App\Enums\EstadoLista;
use Database\Factories\ListaProductoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Productos que comparten varios clientes. Cada SKU puede tener aquí un factor de flete propio.
 *
 * Lo que un cliente ve se lee con Cliente::productos() y Cliente::factorFlete(), que suman sus excepciones.
 * Los precios no se guardan: se calculan en App\Support\PrecioConsumidor.
 *
 * @property string $nombre
 * @property EstadoLista $estado
 */
#[Fillable(['nombre', 'estado'])]
class ListaProducto extends Model
{
    /** @use HasFactory<ListaProductoFactory> */
    use HasFactory;

    protected $table = 'listas_productos';

    protected $attributes = ['estado' => 'activa'];

    protected function casts(): array
    {
        return [
            'estado' => EstadoLista::class,
        ];
    }

    /** El `factor_flete` del pivote es el de esta lista; nulo usa el del SKU. */
    public function skus(): BelongsToMany
    {
        return $this->belongsToMany(Sku::class, 'lista_producto_sku')->withPivot('factor_flete')->withTimestamps();
    }

    public function clientes(): HasMany
    {
        return $this->hasMany(Cliente::class);
    }

    /** @return Collection<int, ClientType> los tipos de los clientes que la tienen, sin repetir */
    public function tiposDeCliente(): Collection
    {
        return $this->clientes()->vigentes()->with('user')->get()
            ->map(fn (Cliente $cliente): ?ClientType => $cliente->user->tipo_cliente)
            ->filter()->unique()->values();
    }

    /** @return Collection<int, int> ids de los SKU que se permitieron a todos sus clientes, uno por uno: ya no hay qué revisar */
    public function permitidosATodos(): Collection
    {
        $clientes = $this->clientes()->vigentes()->pluck('id');

        return DB::table('cliente_sku')->whereIn('cliente_id', $clientes)->where('permitido', true)
            ->groupBy('sku_id')->havingRaw('count(*) = ?', [$clientes->count()])->pluck('sku_id');
    }

    public function scopeActivas(Builder $query): Builder
    {
        return $query->where('estado', EstadoLista::Activa);
    }

    /**
     * SKU activos que todavía no están en la lista.
     *
     * @return Builder<Sku>
     */
    public function skusFuera(): Builder
    {
        return Sku::query()->activos()->whereNotIn('id', $this->skus()->select('skus.id'));
    }

    /** @return int cuántos agregó */
    public function agregarTodos(): int
    {
        return count($this->skus()->syncWithoutDetaching($this->skusFuera()->pluck('id'))['attached']);
    }

    /**
     * Factor de flete de estos SKU en la lista. Con null vuelven al del SKU.
     *
     * @param  list<int>  $ids  SKU que ya están en la lista
     */
    public function ponerFactor(array $ids, ?float $factor): void
    {
        $this->skus()->newPivotQuery()->whereIn('sku_id', $ids)->update(['factor_flete' => $factor, 'updated_at' => now()]);
    }
}
