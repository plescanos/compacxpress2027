<?php

namespace App\Filament\Forms;

use App\Support\Codigo;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Support\Enums\Size;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Campo `codigo` de clientes y personal: letras, guion y número, sin repetir.
 *
 * - Al crear se llena solo: los campos de los que depende llaman a CampoCodigo::proponer().
 * - Si el código ya existe, avisa al salir del campo y ofrece el siguiente con un botón.
 * - Al editar, si cambian el nombre o el tipo, no se cambia solo, porque puede estar en uso: CampoCodigo::aviso()
 *   pide elegir entre cambiarlo o mantenerlo, y ConfirmaCodigo lo pregunta si se guarda sin elegir.
 * - El que el registro ya traía se respeta, aunque esté repetido o no tenga guion: los datos importados
 *   pueden traerlos así y se debe poder corregir otro campo sin tener que arreglar ese primero.
 */
class CampoCodigo extends TextInput
{
    protected ?Closure $propuesta = null;

    protected ?Closure $propuestaGuardada = null;

    protected ?Closure $motivo = null;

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
                    ->button()
                    ->size(Size::Small)
                    ->visible(fn (string $operation): bool => $operation !== 'view'
                        && ! $this->esperaDecision()
                        && (blank($this->getState()) || $this->errorDelCodigo($this->getState()) !== null || $this->yaNoCorresponde())
                        && $this->sugerencia() !== null)
                    ->action(fn () => $this->usarSugerencia()),
            )
            ->helperText(fn (string $operation): string => $operation === 'create'
                ? $this->ayudaAlCrear
                : 'Letras, guion y número, sin repetir. No cambia solo.');
    }

    /**
     * @param  Closure(Get): ?string  $propuesta  código que corresponde a los datos del formulario
     * @param  Closure(Model): ?string  $guardada  código que corresponde a los datos ya guardados del registro
     * @param  Closure(Get, Model): string  $motivo  qué dato cambió al editar
     */
    public function propuesta(Closure $propuesta, Closure $guardada, Closure $motivo, string $ejemplo, string $ayudaAlCrear): static
    {
        $this->propuesta = $propuesta;
        $this->propuestaGuardada = $guardada;
        $this->motivo = $motivo;
        $this->ejemplo = $ejemplo;
        $this->ayudaAlCrear = $ayudaAlCrear;

        return $this;
    }

    /** Aviso que pide decidir si el código cambia; va junto al campo, en el mismo formulario. */
    public static function aviso(): Aviso
    {
        return Aviso::make(fn (HasSchemas $livewire): string => '¿Cambiar el código a '.self::de($livewire)?->sugerencia().'?')
            ->key('avisoCodigo')
            ->description(fn (HasSchemas $livewire): ?string => self::de($livewire)?->explicacion())
            ->visible(fn (HasSchemas $livewire): bool => self::de($livewire)?->esperaDecision() ?? false)
            ->actions([
                Action::make('cambiarCodigo')
                    ->label(fn (HasSchemas $livewire): string => 'Cambiar a '.self::de($livewire)?->sugerencia())
                    ->button()
                    ->action(fn (HasSchemas $livewire) => self::de($livewire)?->usarSugerencia()),
                Action::make('mantenerCodigo')
                    ->label(fn (HasSchemas $livewire): string => 'Mantener '.self::de($livewire)?->getState())
                    ->button()
                    ->color('gray')
                    ->action(fn (HasSchemas $livewire) => self::de($livewire)?->mantener()),
            ]);
    }

    /** El campo código del formulario de la página, si está visible. */
    public static function de(HasSchemas $livewire): ?self
    {
        // Con ocultos: si no, buscarlo evaluaría la visibilidad del aviso, que a su vez busca este campo.
        $campo = $livewire->getSchemaComponent('form.codigo', withHidden: true);

        return $campo instanceof self && $campo->isVisible() ? $campo : null;
    }

    /** Al editar cambió el nombre o el tipo, el código guardado ya no corresponde y falta elegir qué hacer. */
    public function esperaDecision(): bool
    {
        $livewire = $this->getLivewire();

        return property_exists($livewire, 'codigoRechazado')
            && $this->sinCambios($this->getState())
            && $this->yaNoCorresponde()
            && self::serie($this->propuestaActual()) !== $livewire->codigoRechazado;
    }

    public function explicacion(): string
    {
        $motivo = ($this->motivo)($this->makeGetUtility(), $this->getRecord());

        return "{$motivo} El código actual es {$this->getState()} y ahora le corresponde {$this->sugerencia()}. "
            .'Si el actual ya consta en facturas u otros documentos, conviene mantenerlo.';
    }

    public function mantener(): void
    {
        $this->getLivewire()->codigoRechazado = self::serie($this->propuestaActual());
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

    public function usarSugerencia(): void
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
    public function sugerencia(): ?string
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

        $actual = self::serie($this->propuestaActual());
        $record = $this->getRecord();

        return $actual !== ''
            && $actual !== self::serie($codigo)
            && ($record === null || $actual !== self::serie(($this->propuestaGuardada)($record)));
    }

    /** Letras del código, sin el número: CLFRJP-001 → CLFRJP. */
    private static function serie(?string $codigo): string
    {
        return Str::before((string) Codigo::formatear($codigo), '-');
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
