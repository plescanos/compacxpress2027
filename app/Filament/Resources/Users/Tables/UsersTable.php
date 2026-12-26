<?php

namespace App\Filament\Resources\Users\Tables;

use App\Enums\ClientType;
use App\Enums\UserStatus;
use App\Enums\UserType;
use App\Support\Ciudad;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Nombre')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('email')
                    ->label('Correo')
                    ->searchable(),
                TextColumn::make('tipo_usuario')
                    ->label('Tipo')
                    ->badge()
                    ->sortable(),
                TextColumn::make('tipo_cliente')
                    ->label('Tipo de cliente')
                    ->badge()
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('ciudad')
                    ->label('Ciudad')
                    ->searchable()
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('roles.name')
                    ->label('Roles')
                    ->badge()
                    ->separator(','),
                TextColumn::make('status')
                    ->label('Estado')
                    ->badge(),
                TextColumn::make('last_login_at')
                    ->label('Último ingreso')
                    ->since()
                    ->sortable(),
            ])
            ->defaultSort('name')
            ->filters([
                SelectFilter::make('tipo_usuario')
                    ->label('Tipo')
                    ->options(UserType::class),
                SelectFilter::make('status')
                    ->label('Estado')
                    ->options(UserStatus::class),
                SelectFilter::make('tipo_cliente')
                    ->label('Tipo de cliente')
                    ->options(ClientType::class),
                SelectFilter::make('ciudad')
                    ->label('Ciudad')
                    ->options(fn (): array => array_combine(Ciudad::opciones(), Ciudad::opciones()) ?: []),
                SelectFilter::make('roles')
                    ->label('Rol')
                    ->relationship('roles', 'name'),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }
}
