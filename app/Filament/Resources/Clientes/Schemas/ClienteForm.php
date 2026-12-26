<?php

namespace App\Filament\Resources\Clientes\Schemas;

use App\Enums\ClientType;
use App\Enums\UserStatus;
use App\Enums\UserType;
use App\Filament\Resources\Clientes\Pages\CreateCliente;
use App\Models\Cliente;
use App\Models\User;
use App\Support\Ciudad;
use App\Support\CodigoCliente;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

/**
 * Los campos `acceso.*` son del usuario (tabla users) y los demás, del cliente (tabla clientes).
 * Las páginas los separan al guardar.
 */
class ClienteForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Datos del cliente')
                    ->columns(2)
                    ->schema([
                        TextInput::make('nombre_comercial')
                            ->label('Nombre comercial')
                            ->required()
                            ->live(debounce: 500)
                            ->afterStateUpdated(fn (Get $get, Set $set, HasSchemas $livewire) => self::proponerCodigo($get, $set, $livewire))
                            ->maxLength(255)
                            ->columnSpanFull(),
                        TextInput::make('codigo')
                            ->label('Código')
                            ->maxLength(45)
                            ->rule(fn (?Cliente $record): Closure => self::codigoValido($record))
                            ->dehydrateStateUsing(fn (?string $state, ?Cliente $record): ?string => self::codigoSinCambios($state, $record)
                                ? $record?->codigo
                                : CodigoCliente::formatear($state))
                            // Avisa al salir del campo, sin esperar a guardar.
                            ->live(onBlur: true)
                            ->afterStateUpdated(function (TextInput $component, ?string $state, ?Cliente $record, HasSchemas $livewire): void {
                                $component->state(CodigoCliente::formatear($state));
                                self::avisarCodigo($component, $state, $record, $livewire);
                            })
                            ->hintAction(
                                Action::make('usarCodigoSugerido')
                                    ->label(fn (Get $get): string => 'Usar '.self::codigoSugerido($get))
                                    ->visible(fn (Get $get, ?Cliente $record, string $operation): bool => $operation !== 'view'
                                        && (blank($get('codigo')) || self::errorDelCodigo($get('codigo'), $record) !== null)
                                        && self::codigoSugerido($get) !== null)
                                    ->action(function (Get $get, TextInput $component, ?Cliente $record, HasSchemas $livewire): void {
                                        $sugerido = self::codigoSugerido($get);
                                        $component->state($sugerido);
                                        self::avisarCodigo($component, $sugerido, $record, $livewire);
                                    }),
                            )
                            ->helperText(fn (string $operation): string => $operation === 'create'
                                ? 'Se propone solo, con el tipo de cliente y las iniciales del nombre. Puede cambiarlo: letras, guion y número, sin repetir.'
                                : 'Letras, guion y número, sin repetir. No cambia solo aunque cambie el nombre o el tipo.'),
                        TextInput::make('ruc')
                            ->label('RUC')
                            ->maxLength(45)
                            ->rule(fn (?Cliente $record): Closure => self::rucValido($record)),
                        Select::make('acceso.tipo_cliente')
                            ->label('Tipo de cliente')
                            ->options(ClientType::class)
                            ->native(false)
                            ->required()
                            ->live()
                            ->afterStateUpdated(fn (Get $get, Set $set, HasSchemas $livewire) => self::proponerCodigo($get, $set, $livewire)),
                        Select::make('asesor_id')
                            ->label('Asesor')
                            ->options(fn (?Cliente $record): array => self::asesores($record))
                            ->searchable()
                            ->placeholder('Sin asignar')
                            ->helperText('Aparecen los usuarios activos con el rol Asesor.'),
                        TextInput::make('telefono')
                            ->label('Teléfono')
                            ->maxLength(45),
                        TextInput::make('acceso.ciudad')
                            ->label('Ciudad')
                            ->maxLength(100)
                            ->datalist(fn (): array => Ciudad::opciones())
                            ->helperText('Elija una existente o escriba una nueva.'),
                        Textarea::make('direccion')
                            ->label('Dirección')
                            ->rows(2)
                            ->maxLength(1000)
                            ->columnSpanFull(),
                        TextInput::make('referencia')
                            ->label('Referencia')
                            ->maxLength(200)
                            ->columnSpanFull(),
                    ]),
                Section::make('Acceso al portal')
                    ->description(fn (string $operation): string => $operation === 'create'
                        ? 'Con estos datos se crea su usuario: no hace falta crearlo también en Usuarios.'
                        : 'Es el mismo usuario que aparece en Usuarios: un cambio en una pantalla se ve en la otra.')
                    ->columns(2)
                    ->schema([
                        TextInput::make('acceso.name')
                            ->label('Nombre del contacto')
                            ->helperText('La persona que entra al portal.')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('acceso.phone')
                            ->label('Celular')
                            ->maxLength(30),
                        TextInput::make('acceso.email')
                            ->label('Correo')
                            ->email()
                            ->required()
                            ->unique(table: User::class, column: 'email', ignorable: fn (?Cliente $record): ?User => $record?->user)
                            ->maxLength(255)
                            ->helperText('Con este correo entra al portal.'),
                        Select::make('acceso.status')
                            ->label('Estado')
                            ->options(UserStatus::class)
                            ->default(UserStatus::Activo)
                            ->required()
                            ->native(false)
                            ->helperText('Un cliente inactivo no puede entrar al portal.'),
                        TextInput::make('acceso.password')
                            ->label('Contraseña')
                            ->password()
                            ->revealable()
                            ->rule('min:8')
                            ->hiddenOn('view')
                            ->required(fn (string $operation): bool => $operation === 'create')
                            ->dehydrated(fn (?string $state): bool => filled($state))
                            ->placeholder(fn (string $operation): ?string => $operation === 'edit' ? 'Sin cambios' : null)
                            ->belowContent(fn (string $operation): ?Text => $operation === 'edit'
                                ? Text::make('Déjela vacía para conservar la contraseña actual.')
                                    ->color('warning')
                                    ->icon(Heroicon::ExclamationTriangle)
                                    ->weight(FontWeight::Medium)
                                : Text::make('El sistema no la envía por correo: désela usted al cliente.'))
                            ->columnSpanFull(),
                    ]),
                Section::make('Condiciones de compra')
                    ->description('Por ahora solo se guardan. Se aplicarán cuando existan las órdenes de compra.')
                    ->columns(3)
                    ->schema([
                        TextInput::make('orden_minima')
                            ->label('Orden mínima')
                            ->integer()
                            ->minValue(0)
                            ->maxValue(4294967295),
                        TextInput::make('cupo_mensual')
                            ->label('Cupo mensual')
                            ->prefix('$')
                            ->integer()
                            ->minValue(0)
                            ->maxValue(4294967295)
                            ->helperText('Lo máximo que puede comprar en un mes. Vacío: sin cupo.'),
                        TextInput::make('flete_por_kilo')
                            ->label('Flete por kilo')
                            ->numeric()
                            ->prefix('$')
                            ->step(0.001)
                            ->minValue(0)
                            ->maxValue(99999.999),
                    ]),
                // Datos nuevos y opcionales, separados para poder quitarlos sin tocar lo demás.
                Section::make('Crédito (opcional)')
                    ->description('Por ahora solo se guarda: el sistema todavía no lo controla.')
                    ->columns(2)
                    ->schema([
                        TextInput::make('limite_credito')
                            ->label('Límite de crédito')
                            ->helperText('Lo máximo que puede deber. No es el cupo mensual.')
                            ->numeric()
                            ->prefix('$')
                            ->step(0.01)
                            ->minValue(0)
                            ->maxValue(9999999999.99),
                        TextInput::make('plazo_pago_dias')
                            ->label('Plazo de pago')
                            ->helperText('Días que tiene para pagar.')
                            ->integer()
                            ->suffix('días')
                            ->minValue(0)
                            ->maxValue(365),
                    ]),
                Section::make('Notas internas')
                    ->columnSpanFull()
                    ->schema([
                        Textarea::make('notas')
                            ->hiddenLabel()
                            ->rows(3)
                            ->maxLength(5000)
                            ->helperText('El cliente no las ve.'),
                    ]),
            ]);
    }

    /** @return array<string, mixed> */
    public static function datosDeAcceso(Cliente $cliente): array
    {
        return $cliente->user->only(['name', 'email', 'phone', 'ciudad', 'status', 'tipo_cliente']);
    }

    /** @return array<int, string> asesores activos y el ya asignado, aunque hoy no cumpla */
    private static function asesores(?Cliente $record): array
    {
        return User::query()
            ->where(fn (Builder $query): Builder => $query
                ->active()
                ->where('tipo_usuario', '!=', UserType::Cliente)
                ->whereHas('roles', fn (Builder $query): Builder => $query->where('name', 'asesor')))
            ->when($record?->asesor_id, fn (Builder $query, int $id): Builder => $query->orWhere('id', $id))
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    /**
     * Los datos importados pueden traer códigos repetidos o RUC mal escritos. Solo se validan
     * cuando cambian, para que se pueda corregir otro campo sin tener que arreglar ese primero.
     */
    private static function codigoValido(?Cliente $record): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($record): void {
            $error = self::errorDelCodigo($value, $record);

            if ($error !== null) {
                $fail($error);
            }
        };
    }

    /** Al crear, llena el código a partir del nombre y el tipo, sin pisar uno escrito a mano. */
    private static function proponerCodigo(Get $get, Set $set, HasSchemas $livewire): void
    {
        if (! $livewire instanceof CreateCliente || (filled($get('codigo')) && $get('codigo') !== $livewire->codigoPropuesto)) {
            return;
        }

        $livewire->codigoPropuesto = self::codigoPorNombre($get);
        $set('codigo', $livewire->codigoPropuesto);
        $livewire->resetErrorBag('data.codigo');
    }

    private static function codigoPorNombre(Get $get): ?string
    {
        $tipo = $get('acceso.tipo_cliente');

        return CodigoCliente::proponer($get('nombre_comercial'), is_string($tipo) ? ClientType::tryFrom($tipo) : $tipo);
    }

    /** El siguiente de la serie escrita o, si el campo está vacío, el que sale del nombre y el tipo. */
    private static function codigoSugerido(Get $get): ?string
    {
        return blank($get('codigo')) ? self::codigoPorNombre($get) : CodigoCliente::siguiente($get('codigo'));
    }

    private static function errorDelCodigo(?string $codigo, ?Cliente $record): ?string
    {
        if (blank($codigo) || self::codigoSinCambios($codigo, $record)) {
            return null;
        }

        $codigo = CodigoCliente::formatear($codigo);
        $duenio = CodigoCliente::duenio($codigo, $record);

        $error = match (true) {
            $duenio !== null => "El código {$codigo} ya existe ({$duenio->nombre()}).",
            ! CodigoCliente::esValido($codigo) => 'El código debe tener letras, guion y número, como CLIM-001.',
            default => null,
        };

        if ($error === null) {
            return null;
        }

        $sugerido = CodigoCliente::siguiente($codigo);

        return $sugerido === null ? $error : "{$error} Le sugiero {$sugerido}.";
    }

    /** El código que el registro ya traía se respeta, aunque esté repetido o no tenga guion. */
    private static function codigoSinCambios(?string $codigo, ?Cliente $record): bool
    {
        return $record !== null && CodigoCliente::normalizar($codigo) === CodigoCliente::normalizar($record->codigo);
    }

    /** Muestra o quita el error sin lanzar una excepción, que haría perder lo escrito en los demás campos. */
    private static function avisarCodigo(TextInput $component, ?string $codigo, ?Cliente $record, HasSchemas $livewire): void
    {
        $livewire->resetErrorBag($component->getStatePath());

        $error = self::errorDelCodigo($codigo, $record);

        if ($error !== null) {
            $livewire->addError($component->getStatePath(), $error);
        }
    }

    /** Cliente que ya tiene el código, salvo que sea el que este registro ya traía guardado. */
    private static function codigoOcupado(?string $codigo, ?Cliente $record): ?Cliente
    {
        return CodigoCliente::normalizar($codigo) === CodigoCliente::normalizar($record?->codigo)
            ? null
            : CodigoCliente::duenio($codigo, $record);
    }

    private static function rucValido(?Cliente $record): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($record): void {
            if ($value !== $record?->ruc && ! preg_match('/^(\d{10}|\d{13})$/', (string) $value)) {
                $fail('Debe tener 13 dígitos (RUC) o 10 (cédula).');
            }
        };
    }
}
