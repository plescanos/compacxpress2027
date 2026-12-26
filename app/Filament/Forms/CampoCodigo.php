<?php

namespace App\Filament\Forms;

use App\Support\Codigo;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Contracts\HasSchemas;

/**
 * Campo `codigo` de clientes y personal: letras, guion y número, sin repetir.
 *
 * - Al crear se llena solo: los campos de los que depende llaman a CampoCodigo::proponer().
 * - Si el código ya existe, avisa al salir del campo y ofrece el siguiente con un botón.
 * - El que el registro ya traía se respeta, aunque esté repetido o no tenga guion: los datos importados
 *   pueden traerlos así y se debe poder corregir otro campo sin tener que arreglar ese primero.
 */
class CampoCodigo extends TextInput
{
    protected ?Closure $propuesta = null;

    protected string $ejemplo = '';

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
                        && (blank($this->getState()) || $this->errorDelCodigo($this->getState()) !== null)
                        && $this->sugerencia() !== null)
                    ->action(fn () => $this->escribir($this->sugerencia())),
            );
    }

    /** @param  Closure(Get): ?string  $propuesta  código que corresponde a los datos del formulario */
    public function propuesta(Closure $propuesta, string $ejemplo): static
    {
        $this->propuesta = $propuesta;
        $this->ejemplo = $ejemplo;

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

    /** El siguiente de la serie escrita o, si el campo está vacío, el que sale de los demás datos. */
    private function sugerencia(): ?string
    {
        return blank($this->getState())
            ? ($this->propuesta)($this->makeGetUtility())
            : Codigo::siguiente($this->getState());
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
