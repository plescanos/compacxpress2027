<?php

namespace App\Filament\Forms;

use App\Support\Codigo;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Contracts\HasSchemas;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Campo `codigo` de clientes y personal: letras, guion y número, sin repetir.
 *
 * - Al crear se llena solo: los campos de los que depende llaman a CampoCodigo::proponer().
 * - Si el código ya existe, avisa al salir del campo y ofrece el siguiente con un botón.
 * - Si cambian el nombre o el tipo y el código ya no corresponde (al editar, o si se escribió a mano), no se cambia
 *   solo, porque puede estar en uso: se ofrece el nuevo con el botón.
 * - El que el registro ya traía se respeta, aunque esté repetido o no tenga guion: los datos importados
 *   pueden traerlos así y se debe poder corregir otro campo sin tener que arreglar ese primero.
 */
class CampoCodigo extends TextInput
{
    protected ?Closure $propuesta = null;

    protected ?Closure $propuestaGuardada = null;

    protected string $ejemplo = '';

    protected string $ayudaAlCrear = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this
            ->label('Código')
            ->maxLength(45)
            ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                $error = $this->errorDelCodigo($value);

                if ($error !== null) {
                    $fail($error);
                }
            })
            ->dehydrateStateUsing(fn (?string $state): ?string => $this->sinCambios($state)
                ? $this->getRecord()->codigo
                : Codigo::formatear($state))
            ->live(onBlur: true)
            ->afterStateUpdated(fn (?string $state) => $this->escribir(Codigo::formatear($state)))
            ->hintAction(
                Action::make('usarCodigoSugerido')
                    ->label(fn (): string => 'Usar '.$this->sugerencia())
                    ->visible(fn (string $operation): bool => $operation !== 'view'
                        && (blank($this->getState()) || $this->errorDelCodigo($this->getState()) !== null || $this->yaNoCorresponde())
                        && $this->sugerencia() !== null)
                    ->action(fn () => $this->usarSugerencia()),
            )
            ->helperText(fn (string $operation): string => match (true) {
                $operation === 'edit' && $this->yaNoCorresponde() => "Con los datos nuevos le corresponde {$this->sugerencia()}. No cambia solo: pulse \"Usar\" si quiere reemplazarlo.",
                $operation === 'create' => $this->ayudaAlCrear,
                default => 'Letras, guion y número, sin repetir. No cambia solo.',
            });
    }

    /**
     * @param  Closure(Get): ?string  $propuesta  código que corresponde a los datos del formulario
     * @param  Closure(Model): ?string  $guardada  código que corresponde a los datos ya guardados del registro
     */
    public function propuesta(Closure $propuesta, Closure $guardada, string $ejemplo, string $ayudaAlCrear): static
    {
        $this->propuesta = $propuesta;
        $this->propuestaGuardada = $guardada;
        $this->ejemplo = $ejemplo;
        $this->ayudaAlCrear = $ayudaAlCrear;

        return $this;
    }

    /** Al crear, llena el código con la propuesta, sin pisar uno escrito a mano. */
    public static function proponer(Get $get, Set $set, HasSchemas $livewire, ?string $propuesta): void
    {
        if (! property_exists($livewire, 'codigoPropuesto') || (filled($get('codigo')) && $get('codigo') !== $livewire->codigoPropuesto)) {
            return;
        }

        $livewire->codigoPropuesto = $propuesta;
        $set('codigo', $propuesta);
        $livewire->resetErrorBag('data.codigo');
    }

    /** Pone el código y muestra o quita el error, sin lanzar una excepción que haría perder lo escrito en los demás campos. */
    private function escribir(?string $codigo): void
    {
        $this->state($codigo);

        $livewire = $this->getLivewire();
        $livewire->resetErrorBag($this->getStatePath());

        $error = $this->errorDelCodigo($codigo);

        if ($error !== null) {
            $livewire->addError($this->getStatePath(), $error);
        }
    }

    private function usarSugerencia(): void
    {
        $sugerencia = $this->sugerencia();
        $livewire = $this->getLivewire();

        // Sigue siendo una propuesta: si luego cambian el nombre o el tipo, se actualiza.
        if (property_exists($livewire, 'codigoPropuesto')) {
            $livewire->codigoPropuesto = $sugerencia;
        }

        $this->escribir($sugerencia);
    }

    /** El que sale de los demás datos o, si el código escrito tiene un error, el siguiente de su serie. */
    private function sugerencia(): ?string
    {
        return blank($this->getState()) || $this->yaNoCorresponde()
            ? $this->propuestaActual()
            : Codigo::siguiente($this->getState());
    }

    private function propuestaActual(): ?string
    {
        return ($this->propuesta)($this->makeGetUtility());
    }

    /**
     * El código es válido, pero sus letras no son las del nombre y tipo actuales. Al editar cuenta solo si
     * esos datos cambiaron, para no proponer otro código a cada cliente importado.
     */
    private function yaNoCorresponde(): bool
    {
        $codigo = $this->getState();

        if (blank($codigo) || $this->errorDelCodigo($codigo) !== null) {
            return false;
        }

        $serie = fn (?string $codigo): string => Str::before((string) Codigo::formatear($codigo), '-');
        $actual = $serie($this->propuestaActual());
        $record = $this->getRecord();

        return $actual !== ''
            && $actual !== $serie($codigo)
            && ($record === null || $actual !== $serie(($this->propuestaGuardada)($record)));
    }

    private function errorDelCodigo(?string $codigo): ?string
    {
        if (blank($codigo) || $this->sinCambios($codigo)) {
            return null;
        }

        $codigo = Codigo::formatear($codigo);
        $duenio = Codigo::duenio($codigo, $this->getRecord());

        $error = match (true) {
            $duenio !== null => "El código {$codigo} ya existe ({$duenio}).",
            ! Codigo::esValido($codigo) => "El código debe tener letras, guion y número, como {$this->ejemplo}.",
            default => null,
        };

        if ($error === null) {
            return null;
        }

        $sugerido = Codigo::siguiente($codigo);

        return $sugerido === null ? $error : "{$error} Le sugiero {$sugerido}.";
    }

    private function sinCambios(?string $codigo): bool
    {
        $record = $this->getRecord();

        return $record !== null && Codigo::normalizar($codigo) === Codigo::normalizar($record->codigo);
    }
}
