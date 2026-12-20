<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Enums\UserType;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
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
                        Select::make('type')
                            ->label('Tipo de usuario')
                            ->options(UserType::class)
                            ->default(UserType::Cliente)
                            ->required()
                            ->native(false),
                        Toggle::make('is_active')
                            ->label('Activo')
                            ->default(true)
                            ->helperText('Un usuario inactivo no puede iniciar sesión.'),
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
