<?php

namespace App\Filament\Resources\Roles\Tables;

use App\Models\Role;
use App\Support\Access;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class RolesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('creador'))
            ->columns([
                TextColumn::make('etiqueta')
                    ->label('Rol')
                    ->description(fn (Role $record): ?string => $record->descripcion)
                    ->searchable()
                    ->sortable(),
                TextColumn::make('permissions_count')
                    ->label('Permisos')
                    ->counts('permissions')
                    ->formatStateUsing(fn (int $state): string => $state.' de '.count(Access::PERMISSIONS)),
                TextColumn::make('users_count')
                    ->label('Usuarios')
                    ->counts('users')
                    ->sortable(),
                TextColumn::make('creado_por')
                    ->label('Creado por')
                    ->state(fn (Role $record): string => $record->nombreCreador()),
            ])
            ->defaultSort('etiqueta')
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->hidden(fn (Role $record): bool => $record->isSystem())
                    ->authorizationTooltip(),
            ]);
    }
}
