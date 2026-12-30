<?php

namespace App\Filament\Resources\Clientes\Schemas;

use App\Enums\ClientType;
use App\Enums\UserStatus;
use App\Enums\UserType;
use App\Filament\Forms\CampoCiudad;
use App\Filament\Forms\CampoCodigo;
use App\Models\Cliente;
use App\Models\ListaProducto;
use App\Models\User;
use App\Support\Codigo;
use Closure;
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
                            ->afterStateUpdated(fn (Get $get, Set $set, HasSchemas $livewire) => CampoCodigo::proponer($get, $set, $livewire, self::codigoPropuesto($get)))
                            ->maxLength(255)
                            ->columnSpanFull(),
                        Select::make('acceso.tipo_cliente')
                            ->label('Tipo de cliente')
                            ->options(ClientType::class)
                            ->native(false)
                            ->required()
                            ->live()
                            ->afterStateUpdated(fn (Get $get, Set $set, HasSchemas $livewire) => CampoCodigo::proponer($get, $set, $livewire, self::codigoPropuesto($get))),
                        CampoCodigo::make('codigo')
                            ->propuesta(
                                self::codigoPropuesto(...),
                                guardada: fn (Cliente $record): ?string => Codigo::paraCliente($record->nombre_comercial, $record->user->tipo_cliente),
                                motivo: self::cambioDeDatos(...),
                                ejemplo: 'CLFRJP-001',
                                ayudaAlCrear: 'Se propone solo: CL, letras del tipo, iniciales del nombre y un número. Ej.: CLFRJP-001. Puede cambiarlo, sin repetir.',
                            ),
                        CampoCodigo::aviso(),
                        TextInput::make('ruc')
                            ->label('RUC')
                            ->maxLength(45)
                            ->rule(fn (?Cliente $record): Closure => self::rucValido($record)),
                        Select::make('asesor_id')
                            ->label('Asesor')
                            ->options(fn (?Cliente $record): array => self::asesores($record))
                            ->searchable()
                            ->placeholder('Sin asignar')
                            ->helperText('Aparecen los usuarios activos con el rol Asesor.'),
                        Select::make('lista_producto_id')
                            ->label('Lista de productos')
                            ->options(fn (?Cliente $record): array => self::listas($record))
                            ->searchable()
                            ->placeholder('Sin asignar')
                            ->helperText('Los productos que se le venden; varios clientes pueden compartir la misma. Lo que sea solo para este cliente se cambia en "Productos y precios".'),
                        TextInput::make('telefono')
                            ->label('Teléfono')
                            ->maxLength(45),
                        CampoCiudad::make('acceso.ciudad'),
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
                    ->description('La orden mínima y el cupo por ahora solo se guardan: se aplicarán cuando existan las órdenes de compra.')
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
                            ->maxValue(99999.999)
                            ->helperText('Con él se calculan los precios de sus productos. Si no se le cobra transporte, escriba 0.'),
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

    /** @return array<int, string> listas activas y la ya asignada, aunque hoy esté inactiva */
    private static function listas(?Cliente $record): array
    {
        return ListaProducto::query()
            ->where(fn (Builder $query): Builder => $query->activas())
            ->when($record?->lista_producto_id, fn (Builder $query, int $id): Builder => $query->orWhere('id', $id))
            ->orderBy('nombre')
            ->pluck('nombre', 'id')
            ->all();
    }

    private static function codigoPropuesto(Get $get): ?string
    {
        $tipo = $get('acceso.tipo_cliente');

        return Codigo::paraCliente($get('nombre_comercial'), is_string($tipo) ? ClientType::tryFrom($tipo) : $tipo);
    }

    /** Qué cambió de los datos que forman el código, para explicarlo en el aviso. */
    private static function cambioDeDatos(Get $get, Cliente $record): string
    {
        $tipo = $get('acceso.tipo_cliente');
        $tipo = is_string($tipo) ? ClientType::tryFrom($tipo) : $tipo;
        $anterior = $record->user->tipo_cliente;

        return match (true) {
            $tipo === $anterior => 'Cambió el nombre comercial.',
            $anterior === null => "Eligió el tipo de cliente {$tipo?->getLabel()}.",
            default => "Cambió el tipo de cliente de {$anterior->getLabel()} a {$tipo?->getLabel()}.",
        };
    }

    /** Solo se valida cuando cambia: los datos importados pueden traer RUC mal escritos. */
    private static function rucValido(?Cliente $record): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($record): void {
            if ($value !== $record?->ruc && ! preg_match('/^(\d{10}|\d{13})$/', (string) $value)) {
                $fail('Debe tener 13 dígitos (RUC) o 10 (cédula).');
            }
        };
    }
}
