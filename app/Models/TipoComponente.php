<?php

namespace App\Models;

use App\Models\Concerns\RegistraCambiosDeArmado;
use App\Support\Catalogo;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Clase de parte que puede llevar un armado: envase, tapa, accesorio, etiqueta, sello... Cada una es una columna
 * y un campo en Armados, que aparecen solos al crearla.
 *
 * @property string $slug lo que guarda el componente; no cambia aunque se cambie el nombre
 * @property string $nombre
 * @property string $plural
 * @property bool $obligatorio todo armado debe llevar uno
 * @property bool $varios un armado puede llevar más de uno
 * @property int $orden
 */
#[Fillable(['nombre', 'plural', 'obligatorio', 'varios', 'orden'])]
class TipoComponente extends Model
{
    use RegistraCambiosDeArmado;

    /** La caneca o bidón: el único tipo que el código conoce. Tiene capacidad y no se borra. */
    public const ENVASE = 'envase';

    protected $table = 'tipos_componente';

    protected $attributes = ['obligatorio' => false, 'varios' => false];

    protected function casts(): array
    {
        return ['obligatorio' => 'boolean', 'varios' => 'boolean', 'orden' => 'integer'];
    }

    protected static function booted(): void
    {
        static::saving(function (TipoComponente $tipo): void {
            $tipo->nombre = Str::ucfirst(Str::squish($tipo->nombre));
            $tipo->plural = Str::ucfirst(Str::squish($tipo->plural));
            $tipo->orden ??= (int) self::query()->max('orden') + 10;
        });

        static::creating(function (TipoComponente $tipo): void {
            $base = Catalogo::slug($tipo->nombre);
            $tipo->slug = $base;

            // Si a otro se le cambió el nombre, conserva el slug que este pediría.
            for ($numero = 2; self::query()->where('slug', $tipo->slug)->exists(); $numero++) {
                $tipo->slug = "{$base}_{$numero}";
            }
        });
    }

    /** @return Collection<int, self> */
    public static function ordenados(): Collection
    {
        return self::query()->orderBy('orden')->orderBy('id')->get();
    }

    public function componentes(): HasMany
    {
        return $this->hasMany(Componente::class, 'tipo', 'slug');
    }

    /** Algún armado lleva más de uno: no se puede limitar a uno solo sin perder datos. */
    public function tieneArmadosConVarios(): bool
    {
        return DB::table('armado_componente')
            ->whereIn('componente_id', $this->componentes()->select('id'))
            ->groupBy('armado_id')
            ->havingRaw('count(*) > 1')
            ->select('armado_id')
            ->exists();
    }

    public function datosDeHistorial(): array
    {
        return [
            'Nombre' => $this->nombre,
            'En plural' => $this->plural,
            'Obligatorio' => $this->obligatorio ? 'Sí' : 'No',
            'Puede llevar varios' => $this->varios ? 'Sí' : 'No',
        ];
    }

    protected function referenciaDeHistorial(): array
    {
        return [CambioArmado::TIPO_COMPONENTE, $this->nombre];
    }
}
