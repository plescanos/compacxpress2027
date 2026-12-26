<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Enums\ClientType;
use App\Enums\UserStatus;
use App\Enums\UserType;
use App\Models\User;
use App\Support\Access;
use App\Support\Ciudad;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Callout::make('¿Va a crear un cliente?')
                    ->description('Es mejor hacerlo desde Clientes: ahí llena todos sus datos y su usuario se crea solo. Si lo crea aquí, también aparecerá en Clientes, pero tendrá que completar allá el RUC, el asesor y lo demás.')
                    ->info()
                    ->visibleOn('create')
                    ->columnSpanFull(),
                Section::make('Datos de acceso')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->label('Nombre')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('email')
                            ->label('Correo')
                            ->email()
                            ->required()
                            ->unique(ignoreRecord: true)
                            ->maxLength(255),
                        TextInput::make('phone')
                            ->label('Celular')
                            ->tel()
                            ->maxLength(30),
                        TextInput::make('ciudad')
                            ->label('Ciudad')
                            ->maxLength(100)
                            ->datalist(fn (): array => Ciudad::opciones())
                            ->helperText('Elija una existente o escriba una nueva; se guarda con formato y sin duplicados.'),
                        TextInput::make('password')
                            ->label('Contraseña')
                            ->password()
                            ->revealable()
                            ->rule('min:8')
                            ->required(fn (string $operation): bool => $operation === 'create')
                            ->dehydrated(fn (?string $state): bool => filled($state))
                            ->placeholder(fn (string $operation): ?string => $operation === 'edit' ? 'Sin cambios' : null)
                            ->belowContent(fn (string $operation): ?Text => $operation === 'edit'
                                ? Text::make('Déjela vacía para conservar la contraseña actual.')
                                    ->color('warning')
                                    ->icon(Heroicon::ExclamationTriangle)
                                    ->weight(FontWeight::Medium)
                                : Text::make('El sistema no la envía por correo: désela usted a la persona.')),
                    ]),
                Section::make('Tipo y permisos')
                    ->description('El tipo decide a qué pantalla entra (administración o portal). Los roles deciden qué puede hacer adentro.')
                    ->columns(2)
                    ->schema([
                        Select::make('tipo_usuario')
                            ->label('Tipo de usuario')
                            ->options(UserType::class)
                            ->default(UserType::Cliente)
                            // Solo un superusuario puede nombrar a otro.
                            ->disableOptionWhen(fn (string $value, ?User $record): bool => $value === UserType::Superusuario->value
                                && ! $record?->isSuperusuario()
                                && ! Auth::user()?->isSuperusuario())
                            ->required()
                            ->live()
                            ->native(false)
                            ->helperText(fn (Get $get, ?User $record): ?string => self::ayudaDelTipo($get('tipo_usuario'), $record)),
                        Select::make('status')
                            ->label('Estado')
                            ->options(UserStatus::class)
                            ->default(UserStatus::Activo)
                            ->required()
                            ->native(false)
                            ->helperText('Un usuario inactivo no puede iniciar sesión.'),
                        Select::make('tipo_cliente')
                            ->label('Tipo de cliente')
                            ->options(ClientType::class)
                            ->native(false)
                            ->required()
                            ->visible(fn (Get $get): bool => in_array($get('tipo_usuario'), [UserType::Cliente, UserType::Cliente->value], true)),
                        Select::make('roles')
                            ->label('Roles')
                            ->relationship(
                                'roles',
                                'etiqueta',
                                // Solo alguien de IT puede asignar el rol IT.
                                fn (Builder $query): Builder => $query->when(
                                    ! Auth::user()?->canManageIt(),
                                    fn (Builder $query): Builder => $query->where('name', '!=', Access::ROLE_IT),
                                ),
                            )
                            ->multiple()
                            ->preload()
                            ->helperText('Puede tener varios roles: se suman los permisos de todos. Un cliente nuevo sin rol recibe el rol Cliente.')
                            ->visible(fn (): bool => Auth::user()?->can('roles.gestionar') ?? false)
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    private static function ayudaDelTipo(UserType|string|null $tipo, ?User $record): ?string
    {
        $tipo = is_string($tipo) ? UserType::tryFrom($tipo) : $tipo;

        return match (true) {
            $record?->tipo_usuario === UserType::Cliente && $tipo !== null && $tipo !== UserType::Cliente => 'Dejará de aparecer en Clientes y ya no entrará al portal. Sus datos de cliente se conservan.',
            $tipo === UserType::Cliente => 'Entra al portal. También aparece en Clientes, donde están su RUC, asesor y demás datos.',
            $tipo === UserType::Empresa => 'Entra a la administración y hace lo que permitan sus roles.',
            $tipo === UserType::Superusuario => 'Entra a la administración con todos los permisos, tenga o no roles.',
            default => null,
        };
    }
}
