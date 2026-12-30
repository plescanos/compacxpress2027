<?php

namespace App\Models;

use App\Enums\ClientType;
use App\Enums\EstadoLista;
use App\Enums\UserType;
use Database\Factories\ListaRentabilidadFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Rentabilidad que se deja a un intermediario (franquiciado, corporativo, hotelero...): con ella sale a cuánto le compra
 * a la empresa (ver PrecioCompra). Tiene un porcentaje general y, si hace falta, otro propio en algunos SKU.
 *
 * @property string $nombre
 * @property ?ClientType $tipo_cliente
 * @property ?string $porcentaje
 * @property EstadoLista $estado
 */
#[Fillable(['nombre', 'tipo_cliente', 'porcentaje', 'estado'])]
class ListaRentabilidad extends Model
{
    /** @use HasFactory<ListaRentabilidadFactory> */
    use HasFactory;

    protected $table = 'listas_rentabilidad';

    protected $attributes = ['estado' => 'activa'];

    /** @var ?array<int, float> porcentajes propios ya leídos: id del SKU => porcentaje */
    private ?array $propios = null;

    protected function casts(): array
    {
        return [
            'tipo_cliente' => ClientType::class,
            'estado' => EstadoLista::class,
            'porcentaje' => 'decimal:2',
        ];
    }

    /** SKU con un porcentaje propio en esta lista. */
    public function excepciones(): BelongsToMany
    {
        return $this->belongsToMany(Sku::class, 'lista_rentabilidad_sku')->withPivot('porcentaje')->withTimestamps();
    }

    public function scopeActivas(Builder $query): Builder
    {
        return $query->where('estado', EstadoLista::Activa);
    }

    /** El porcentaje propio del SKU, o null si usa el general. */
    public function porcentajePropio(Sku $sku): ?float
    {
        $this->propios ??= $this->excepciones()->toBase()->pluck('lista_rentabilidad_sku.porcentaje', 'skus.id')
            ->map(fn (string|float|int $porcentaje): float => (float) $porcentaje)->all();

        return $this->propios[$sku->getKey()] ?? null;
    }

    /** El que se aplica al SKU: el propio o, si no tiene, el general. Null si no hay ninguno. */
    public function porcentajeDe(Sku $sku): ?float
    {
        return $this->porcentajePropio($sku) ?? ($this->porcentaje === null ? null : (float) $this->porcentaje);
    }

    /**
     * Pone un porcentaje propio a estos SKU. Con null vuelven al general.
     *
     * @param  list<int>  $ids
     */
    public function ponerPorcentaje(array $ids, ?float $porcentaje): void
    {
        $porcentaje === null
            ? $this->excepciones()->detach($ids)
            : $this->excepciones()->syncWithoutDetaching(array_fill_keys($ids, ['porcentaje' => $porcentaje]));
        $this->propios = null;
    }

    /**
     * Clientes activos que compran con esta lista: los que la tienen asignada y, si es la general de un tipo,
     * los de ese tipo que no tienen otra activa.
     *
     * @return Builder<Cliente>
     */
    public function clientes(): Builder
    {
        return Cliente::query()
            ->whereHas('user', fn (Builder $query): Builder => $query->active()->where('tipo_usuario', UserType::Cliente))
            ->where(fn (Builder $query): Builder => $query
                ->where('lista_rentabilidad_id', $this->getKey())
                ->when($this->tipo_cliente, fn (Builder $query, ClientType $tipo): Builder => $query->orWhere(fn (Builder $query): Builder => $query
                    ->whereDoesntHave('listaAsignada', fn (Builder $query): Builder => $query->activas())
                    ->whereHas('user', fn (Builder $query): Builder => $query->where('tipo_cliente', $tipo)))));
    }
}
