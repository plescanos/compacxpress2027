<?php

namespace App\Models;

use App\Enums\ClientType;
use App\Models\Concerns\RegistraCambiosDeArmado;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\AsEnumCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * Cómo se arma una caneca, según la terminación de su código: G-DA05-007 lleva el armado 007.
 * Dice también para qué tipos de cliente es, salvo en los SKU que tienen los suyos (Sku::tiposDeCliente()).
 *
 * @property string $terminacion es lo que guarda el SKU, por eso no cambia después de creada
 * @property string $envase
 * @property ?string $capacidad_kg lo que cabe en el envase; lo que trae el SKU lo dice su presentación
 * @property ?bool $respirador null si no se indica
 * @property ?bool $tapa_con_accesorio null si no se indica
 * @property ?string $etiqueta
 * @property ?Collection<int, ClientType> $tipos_cliente null es para todos
 * @property bool $por_confirmar `tipos_cliente` es un valor de relleno: solo lo ve IT
 */
#[Fillable(['terminacion', 'envase', 'capacidad_kg', 'respirador', 'tapa_con_accesorio', 'etiqueta', 'tipos_cliente', 'por_confirmar'])]
class Armado extends Model
{
    use RegistraCambiosDeArmado;

    /** Todas las canecas llevan el mismo sello, por eso no es un dato de cada armado. */
    public const SELLO = 'Rojo de plástico';

    protected $table = 'armados';

    protected $attributes = ['por_confirmar' => false];

    protected function casts(): array
    {
        return [
            'capacidad_kg' => 'decimal:3',
            'respirador' => 'boolean',
            'tapa_con_accesorio' => 'boolean',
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

        // Un armado nuevo se asigna a las canecas que ya tenían esa terminación.
        static::created(function (Armado $armado): void {
            Sku::query()->whereNull('armado')->where('codigo', 'like', "%-{$armado->terminacion}")->get()
                ->filter(fn (Sku $sku): bool => self::proponer($sku->codigo, $sku->nombre) === $armado->terminacion)
                // Uno por uno, para que cada SKU quede en el historial.
                ->each(fn (Sku $sku): bool => $sku->update(['armado' => $armado->terminacion]));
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
        $siNo = fn (?bool $valor): ?string => $valor === null ? null : ($valor ? 'Sí' : 'No');

        return [
            'Envase' => $this->envase,
            'Capacidad' => $this->capacidad_kg === null ? null : (float) $this->capacidad_kg.' kg',
            'Respirador' => $siNo($this->respirador),
            'Tapa con accesorio' => $siNo($this->tapa_con_accesorio),
            'Etiqueta' => $this->etiqueta,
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

    /** "Caneca azul reciclada de 30 kg, con respirador, tapa sin accesorio, etiqueta genérica". */
    public function descripcion(): string
    {
        $conSin = fn (?bool $lleva): string => $lleva ? 'con' : 'sin';

        return implode(', ', array_filter([
            $this->envase.($this->capacidad_kg === null ? '' : ' de '.(float) $this->capacidad_kg.' kg'),
            $this->respirador === null ? null : "{$conSin($this->respirador)} respirador",
            $this->tapa_con_accesorio === null ? null : "tapa {$conSin($this->tapa_con_accesorio)} accesorio",
            blank($this->etiqueta) ? null : 'etiqueta '.mb_strtolower($this->etiqueta),
        ]));
    }
}
