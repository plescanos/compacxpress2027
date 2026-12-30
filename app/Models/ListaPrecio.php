<?php

namespace App\Models;

use App\Enums\ClientType;
use App\Enums\EstadoLista;
use App\Support\Ciudad;
use Database\Factories\ListaPrecioFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Lista de precios para el consumidor final (el que compra a los franquiciados) de una ciudad: los SKU que incluye.
 * El flete sale de cada franquiciado y el precio no se guarda (ver PrecioConsumidor). Lo que paga el franquiciado no sale de aquí.
 *
 * @property string $nombre
 * @property ?string $ciudad
 * @property EstadoLista $estado
 */
#[Fillable(['nombre', 'ciudad', 'estado'])]
class ListaPrecio extends Model
{
    /** @use HasFactory<ListaPrecioFactory> */
    use HasFactory;

    protected $table = 'listas_precios';

    protected $attributes = ['estado' => 'activa'];

    protected function casts(): array
    {
        return [
            'estado' => EstadoLista::class,
        ];
    }

    /** Se guarda como slug ("santo_domingo"); para mostrarla, Ciudad::nombre(). */
    protected function ciudad(): Attribute
    {
        return Attribute::set(fn (?string $value): ?string => Ciudad::slug($value));
    }

    /** La lista activa de una ciudad o, si no tiene, la que vale para todas (sin ciudad). Entre varias, la más antigua. */
    public static function paraCiudad(?string $ciudad): ?self
    {
        return self::query()
            ->where('estado', EstadoLista::Activa)
            ->where(fn (Builder $query): Builder => $query->where('ciudad', $ciudad)->orWhereNull('ciudad'))
            ->orderByRaw('ciudad is null')
            ->orderBy('id')
            ->first();
    }

    public function skus(): BelongsToMany
    {
        return $this->belongsToMany(Sku::class, 'lista_precio_sku')->withTimestamps();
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
     * Franquiciados activos de la ciudad de la lista, o todos si no tiene ciudad. Su flete por kilo es el de los precios.
     *
     * @return Builder<Cliente>
     */
    public function franquiciados(): Builder
    {
        return Cliente::query()->vigentes()->with('user')->whereHas('user', fn (Builder $query): Builder => $query
            ->active()
            ->where('tipo_cliente', ClientType::Franquiciado)
            ->when($this->ciudad, fn (Builder $query, string $ciudad): Builder => $query->where('ciudad', $ciudad)));
    }
}
