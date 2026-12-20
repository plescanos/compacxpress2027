<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Enums\UserStatus;
use App\Enums\UserType;
use App\Models\User;
use App\Support\Ciudad;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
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
                            ->helperText(fn (string $operation): ?string => $operation === 'edit'
                                ? 'Déjela vacía para no cambiarla.'
                                : null),
                    ]),
                Section::make('Tipo y permisos')
                    ->columns(2)
                    ->schema([
                        Select::make('tipo_usuario')
                            ->label('Tipo de usuario')
                            ->options(UserType::class)
                            ->default(UserType::Cliente)
                            ->required()
                            ->live()
                            ->native(false),
                        Select::make('status')
                            ->label('Estado')
                            ->options(UserStatus::class)
                            ->default(UserStatus::Activo)
                            ->required()
                            ->native(false)
                            ->helperText('Un usuario inactivo no puede iniciar sesión.'),
                        TextInput::make('tipo_cliente')
                            ->label('Tipo de cliente')
                            ->maxLength(50)
                            ->datalist(fn (): array => User::query()->whereNotNull('tipo_cliente')->distinct()->orderBy('tipo_cliente')->pluck('tipo_cliente')->all())
                            ->visible(fn (Get $get): bool => in_array($get('tipo_usuario'), [UserType::Cliente, UserType::Cliente->value], true)),
                        Select::make('roles')
                            ->label('Roles')
                            ->relationship('roles', 'name')
                            ->multiple()
                            ->preload()
                            ->visible(fn (): bool => Auth::user()?->can('roles.gestionar') ?? false)
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
