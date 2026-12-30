<?php

namespace App\Models;

use App\Enums\EstadoLista;
use App\Enums\UserType;
use App\Support\Codigo;
use Database\Factories\ClienteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Datos comerciales de un cliente. Cada usuario de tipo cliente tiene exactamente uno,
 * que se crea solo al guardar el usuario (ver User::booted).
 *
 * @property ?string $codigo
 * @property ?string $nombre_comercial
 * @property ?int $asesor_id
 * @property-read User $user
 * @property-read ?User $asesor
 */
#[Fillable([
    'codigo', 'nombre_comercial', 'ruc', 'direccion', 'telefono', 'referencia', 'notas', 'asesor_id',
    'orden_minima', 'cupo_mensual', 'flete_por_kilo', 'limite_credito', 'plazo_pago_dias', 'lista_rentabilidad_id',
])]
class Cliente extends Model
{
    /** @use HasFactory<ClienteFactory> */
    use HasFactory;

    protected $table = 'clientes';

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

    /** Lista de rentabilidad propia. La que se aplica la da listaRentabilidad(). */
    public function listaAsignada(): BelongsTo
    {
        return $this->belongsTo(ListaRentabilidad::class, 'lista_rentabilidad_id');
    }

    /** Con la que compra: la asignada, si está activa, o la general de su tipo de cliente. */
    public function listaRentabilidad(): ?ListaRentabilidad
    {
        if ($this->listaAsignada?->estado === EstadoLista::Activa) {
            return $this->listaAsignada;
        }

        return $this->user->tipo_cliente === null
            ? null
            : ListaRentabilidad::query()->activas()->where('tipo_cliente', $this->user->tipo_cliente)->first();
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
