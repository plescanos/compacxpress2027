<?php

namespace App\Models;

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
 * Lista de precios para el consumidor final (el que compra a los franquiciados) de un local o ciudad: los SKU que
 * incluye y su flete por kilo. Lo que paga el franquiciado no sale de aquí.
 * El precio no se guarda: sale siempre del PVP y el volumen que el SKU tiene hoy.
 *
 * @property string $nombre
 * @property ?string $ciudad
 * @property ?string $flete_por_kilo
 * @property EstadoLista $estado
 */
#[Fillable(['nombre', 'ciudad', 'flete_por_kilo', 'estado'])]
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
            'flete_por_kilo' => 'decimal:3',
        ];
    }

    /** Se guarda como slug ("santo_domingo"); para mostrarla, Ciudad::nombre(). */
    protected function ciudad(): Attribute
    {
        return Attribute::set(fn (?string $value): ?string => Ciudad::slug($value));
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

    /** Flete de una unidad del SKU: su volumen por el flete por kilo. Null si falta alguno de los dos. */
    public function flete(Sku $sku): ?float
    {
        $volumen = $sku->peso();

        return $this->flete_por_kilo === null || $volumen === null ? null : round($volumen * (float) $this->flete_por_kilo, 3);
    }

    /** PVP al consumidor final, con IVA y flete. Null si falta un dato para calcularlo. */
    public function precio(Sku $sku): ?float
    {
        $pvp = $sku->precioConIva();
        $flete = $this->flete($sku);

        return $pvp === null || $flete === null ? null : round($pvp + $flete, 2);
    }

    /** Lo que hay que completar para tener el precio final. Null si no falta nada. */
    public function loQueFalta(Sku $sku): ?string
    {
        return match (true) {
            $sku->precioConIva() === null => 'Falta el PVP',
            $sku->peso() === null => 'Falta el volumen',
            $this->flete_por_kilo === null => 'Falta el flete',
            default => null,
        };
    }
}
