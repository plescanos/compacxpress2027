<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Un cambio en un armado, en sus partes, o en la excepción de un SKU o de un cliente. Se anota solo, desde los modelos (RegistraCambiosDeArmado),
 * venga de una pantalla, de una carga o de la consola. Ninguna pantalla los cambia ni los borra.
 *
 * @property string $nombre quién lo hizo, con su nombre de ese momento
 * @property ?string $cargo sus roles de ese momento
 * @property string $tipo una de las claves de TIPOS
 * @property string $referencia terminación, código o nombre
 * @property string $accion creado, cambiado o borrado
 * @property list<array{dato: string, antes: ?string, despues: ?string}> $cambios
 */
#[Fillable(['user_id', 'nombre', 'cargo', 'tipo', 'referencia', 'accion', 'cambios'])]
class CambioArmado extends Model
{
    public const UPDATED_AT = null;

    public const ARMADO = 'armado';

    public const SKU = 'sku';

    public const COMPONENTE = 'componente';

    public const TIPO_COMPONENTE = 'tipo_componente';

    /** Un producto que se le permite a un cliente aunque no sea para su tipo. */
    public const CLIENTE = 'cliente';

    /** @var array<string, string> tipo => nombre para mostrar */
    public const TIPOS = [
        self::ARMADO => 'Envase',
        self::COMPONENTE => 'Pieza',
        self::TIPO_COMPONENTE => 'Tipo de pieza',
        self::SKU => 'SKU',
        self::CLIENTE => 'Cliente',
    ];

    /** Marca de un valor de relleno. Quien no es de IT lee "Por definir" en su lugar. */
    public const PROVISIONAL = ' (provisional)';

    protected $table = 'cambios_armados';

    protected function casts(): array
    {
        return ['cambios' => 'json:unicode'];
    }

    /**
     * Anota solo los datos que cambiaron; si no cambió ninguno, nada.
     *
     * @param  array<string, ?string>  $antes  dato => valor como se lee en pantalla
     * @param  array<string, ?string>  $despues
     */
    public static function anotar(string $tipo, string $referencia, string $accion, array $antes, array $despues): void
    {
        $cambios = [];

        foreach (array_keys($antes + $despues) as $dato) {
            if (($antes[$dato] ?? null) !== ($despues[$dato] ?? null)) {
                $cambios[] = ['dato' => $dato, 'antes' => $antes[$dato] ?? null, 'despues' => $despues[$dato] ?? null];
            }
        }

        if ($cambios === []) {
            return;
        }

        $autor = auth()->user();

        self::query()->create([
            'user_id' => $autor?->id,
            'nombre' => $autor?->name ?? 'Sistema',
            'cargo' => $autor?->cargo(),
            'tipo' => $tipo,
            'referencia' => $referencia,
            'accion' => $accion,
            'cambios' => $cambios,
        ]);
    }

    /** @return list<string> "Envase: de Caneca blanca a Caneca azul" */
    public function textos(): array
    {
        $valor = fn (?string $texto): string => match (true) {
            blank($texto) => 'vacío',
            str_ends_with($texto, self::PROVISIONAL) && ! User::veAvisosDeIt() => 'Por definir',
            default => $texto,
        };

        return array_map(fn (array $cambio): string => $this->accion === 'cambiado'
            ? "{$cambio['dato']}: de \"{$valor($cambio['antes'])}\" a \"{$valor($cambio['despues'])}\""
            : "{$cambio['dato']}: {$valor($cambio['despues'] ?? $cambio['antes'])}", $this->cambios);
    }

    public function titulo(): string
    {
        return self::TIPOS[$this->tipo]." {$this->referencia} ".($this->tipo === self::COMPONENTE ? Str::replaceLast('o', 'a', $this->accion) : $this->accion);
    }
}
