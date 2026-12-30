<?php

namespace App\Models;

use App\Models\Concerns\RegistraCambiosDeArmado;
use App\Support\Catalogo;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;

/**
 * Una parte con la que se arma un envase: "Caneca azul reciclada de 30 kg", "Respirador", "Etiqueta genérica".
 *
 * @property string $tipo slug de su TipoComponente
 * @property string $nombre completo, porque se lee solo en los armados y en el historial
 * @property ?string $codigo el del cartel de la fábrica, como C2 o T5
 * @property ?string $capacidad_kg solo en envases: lo que cabe; lo que trae el SKU lo dice su presentación
 * @property ?string $nota
 * @property bool $activo inactivo no se ofrece en otros armados; los que ya lo usan lo conservan
 * @property-read TipoComponente $datosTipo
 */
#[Fillable(['tipo', 'nombre', 'codigo', 'capacidad_kg', 'nota', 'activo'])]
class Componente extends Model
{
    use RegistraCambiosDeArmado;

    protected $table = 'componentes';

    protected $attributes = ['activo' => true];

    protected function casts(): array
    {
        return ['capacidad_kg' => 'decimal:3', 'activo' => 'boolean'];
    }

    protected function nombre(): Attribute
    {
        return Attribute::set(fn (string $value): string => Str::ucfirst(Str::squish($value)));
    }

    protected function codigo(): Attribute
    {
        return Attribute::set(fn (?string $value): ?string => blank($value) ? null : Str::upper(Str::squish($value)));
    }

    public function datosTipo(): BelongsTo
    {
        return $this->belongsTo(TipoComponente::class, 'tipo', 'slug');
    }

    public function armados(): BelongsToMany
    {
        return $this->belongsToMany(Armado::class, 'armado_componente')->orderBy('terminacion');
    }

    /** En el orden de sus tipos: envase, tapa, accesorio... */
    public function scopePorTipo(Builder $query): Builder
    {
        return $query
            ->orderBy(TipoComponente::query()->select('orden')->whereColumn('slug', 'componentes.tipo')->limit(1))
            ->orderBy('componentes.capacidad_kg')
            // Las tapas dicen su tamaño solo en el nombre, donde 220 va antes que 30; su código sí las ordena.
            ->orderBy('componentes.codigo')
            ->orderBy('componentes.nombre');
    }

    /** El de ese tipo que se llama igual, sin contar mayúsculas ni tildes. */
    public static function igualA(string $tipo, string $nombre, ?self $excepto = null): ?self
    {
        return self::query()->where('tipo', $tipo)->get()
            ->first(fn (self $otro): bool => ! $otro->is($excepto) && Catalogo::slug($otro->nombre) === Catalogo::slug($nombre));
    }

    public function datosDeHistorial(): array
    {
        return [
            'Tipo' => $this->datosTipo?->nombre,
            'Nombre' => $this->nombre,
            'Código' => $this->codigo,
            'Capacidad' => $this->capacidad_kg === null ? null : (float) $this->capacidad_kg.' kg',
            'Nota' => $this->nota,
            'Activo' => $this->activo ? 'Sí' : 'No',
        ];
    }

    protected function referenciaDeHistorial(): array
    {
        return [CambioArmado::COMPONENTE, $this->nombre];
    }
}
