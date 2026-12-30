<?php

namespace App\Models;

use App\Enums\ClientType;
use App\Models\Concerns\RegistraCambiosDeArmado;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\AsEnumCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Cómo se arma una caneca, según la terminación de su código: G-DA05-007 lleva el armado 007.
 * Dice también para qué tipos de cliente es, salvo en los SKU que tienen los suyos (Sku::tiposDeCliente()).
 *
 * @property string $terminacion es lo que guarda el SKU, por eso no cambia después de creada
 * @property-read Collection<int, Componente> $componentes su envase, tapa, accesorios... del catálogo de la gestión de envases
 * @property ?Collection<int, ClientType> $tipos_cliente null es para todos
 * @property bool $por_confirmar `tipos_cliente` es un valor de relleno: solo lo ve IT
 */
#[Fillable(['terminacion', 'tipos_cliente', 'por_confirmar'])]
class Armado extends Model
{
    use RegistraCambiosDeArmado;

    protected $table = 'armados';

    /** Sin sus partes no se puede describir. */
    protected $with = ['componentes'];

    protected $attributes = ['por_confirmar' => false];

    protected function casts(): array
    {
        return [
            'tipos_cliente' => AsEnumCollection::of(ClientType::class),
            'por_confirmar' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Armado $armado): void {
            if ($armado->tipos_cliente?->isEmpty()) {
                $armado->tipos_cliente = null;
            }
        });

        // Al borrarlo se pierden sus partes, y el historial las necesita.
        static::deleting(fn (Armado $armado): Armado => $armado->loadMissing('componentes'));

        // Un armado nuevo se asigna a las canecas que ya tenían esa terminación.
        static::created(function (Armado $armado): void {
            Sku::query()->whereNull('armado')->where('codigo', 'like', "%-{$armado->terminacion}")->get()
                ->filter(fn (Sku $sku): bool => self::proponer($sku->codigo, $sku->nombre) === $armado->terminacion)
                // Uno por uno, para que cada SKU quede en el historial.
                ->each(fn (Sku $sku): bool => $sku->update(['armado' => $armado->terminacion]));
        });
    }

    public function componentes(): BelongsToMany
    {
        return $this->belongsToMany(Componente::class, 'armado_componente')->porTipo();
    }

    /** @return Collection<int, Componente> los que lleva de un tipo */
    public function componentesDe(string $tipo): Collection
    {
        return $this->componentes->where('tipo', $tipo)->values();
    }

    /**
     * Guarda sus datos y sus partes juntos, con una sola anotación en el historial.
     *
     * @param  array<string, mixed>  $datos
     * @param  array<string, int|string|list<int|string>|null>  $partes  slug del tipo => id o ids; los tipos que no vienen no cambian
     */
    public function guardarCon(array $datos, array $partes): static
    {
        return DB::transaction(function () use ($datos, $partes): static {
            $accion = $this->exists ? 'cambiado' : 'creado';
            $antes = $this->exists ? $this->datosDeHistorial() : [];

            $this->sinAnotar(fn (): bool => $this->fill($datos)->save());

            $otras = $this->componentes()->whereNotIn('componentes.tipo', array_keys($partes))->pluck('componentes.id');
            $elegidas = Componente::query()->whereIn('tipo', array_keys($partes))->whereKey(collect($partes)->flatten()->filter())->pluck('id');
            $this->componentes()->sync($otras->merge($elegidas));
            $this->load('componentes');

            $this->anotarCambio($accion, $antes, $this->datosDeHistorial());

            return $this;
        });
    }

    public function skus(): HasMany
    {
        return $this->hasMany(Sku::class, 'armado', 'terminacion');
    }

    /**
     * El que le toca a un SKU por su código, o null si no parece una caneca.
     *
     * La terminación sola no basta: C-DP-004 es un perfume y VR-PCK-004, un paquete. El nombre también debe
     * decir caneca o dispensador, o traer 20 kg o más.
     */
    public static function proponer(?string $codigo, ?string $nombre): ?string
    {
        $esCaneca = preg_match('/\bCAN(ECA)?S?\b|\bDISPENSADOR|\b([2-9]\d|[12]\d{2})\s*KGS?\b/iu', (string) $nombre)
            && ! preg_match('/\b(EMPAQUE|REPUESTO|LLAVE|V[AÁ]LVULA|SACO|FUNDA|CAJA)/iu', (string) $nombre);

        if (! $esCaneca || ! preg_match('/-(\d{3})$/', (string) Sku::normalizarCodigo($codigo), $partes)) {
            return null;
        }

        return self::query()->where('terminacion', $partes[1])->value('terminacion');
    }

    /** Para quién es, como se lee en pantalla. Un valor de relleno solo lo ve IT. */
    public function paraQuien(): string
    {
        if ($this->por_confirmar && ! User::veAvisosDeIt()) {
            return 'Por definir';
        }

        return $this->tipos_cliente === null ? 'Todos' : ucfirst(Sku::nombresDeTipos($this->tipos_cliente));
    }

    public function datosDeHistorial(): array
    {
        return [
            // Todos los tipos, también los que no lleva: así se anota cuando se quita una parte.
            ...TipoComponente::ordenados()->mapWithKeys(fn (TipoComponente $tipo): array => [
                $tipo->nombre => $this->componentesDe($tipo->slug)->pluck('nombre')->implode(', ') ?: null,
            ])->all(),
            'Para quién' => ($this->tipos_cliente === null ? 'Todos' : ucfirst(Sku::nombresDeTipos($this->tipos_cliente))).($this->por_confirmar ? CambioArmado::PROVISIONAL : ''),
        ];
    }

    protected function referenciaDeHistorial(): array
    {
        return [CambioArmado::ARMADO, $this->terminacion];
    }

    /** @return array<string, string> para elegirlo en un formulario o un filtro */
    public static function opciones(): array
    {
        return self::query()->orderBy('terminacion')->get()
            ->mapWithKeys(fn (self $armado): array => [$armado->terminacion => "{$armado->terminacion} · {$armado->descripcion()}"])
            ->all();
    }

    /** "Caneca azul reciclada de 30 kg, tapa reciclada para caneca de 30 kg, respirador, etiqueta genérica". */
    public function descripcion(): string
    {
        return Str::ucfirst($this->componentes->map(fn (Componente $parte): string => Str::lcfirst($parte->nombre))->implode(', '));
    }
}
