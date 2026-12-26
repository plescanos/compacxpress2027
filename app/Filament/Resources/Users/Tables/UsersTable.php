<?php

namespace App\Filament\Resources\Users\Tables;

use App\Enums\ClientType;
use App\Enums\UserStatus;
use App\Enums\UserType;
use App\Models\User;
use App\Support\Ciudad;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('cliente'))
            ->columns([
                TextColumn::make('codigo')
                    ->label('Código')
                    ->state(fn (User $record): ?string => $record->tipo_usuario === UserType::Cliente ? $record->cliente?->codigo : $record->codigo)
                    ->placeholder('—')
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where(
                        fn (Builder $query): Builder => $query
                            ->whereLike('codigo', "%{$search}%")
                            ->orWhereHas('cliente', fn (Builder $query): Builder => $query->whereLike('codigo', "%{$search}%"))
                    )),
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
                    ->state(fn (User $record): ClientType|string => match (true) {
                        $record->tipo_usuario !== UserType::Cliente => 'N/A',
                        $record->tipo_cliente === null => 'Sin asignar',
                        default => $record->tipo_cliente,
                    })
                    ->color(fn (ClientType|string $state): string => match ($state) {
                        'N/A' => 'gray',
                        'Sin asignar' => 'warning',
                        default => 'primary',
                    })
                    ->toggleable(),
                TextColumn::make('ciudad')
                    ->label('Ciudad')
                    ->formatStateUsing(fn (string $state): ?string => Ciudad::nombre($state))
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereLike('ciudad', '%'.(Ciudad::slug($search) ?? $search).'%'))
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('roles.etiqueta')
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
                    ->options(fn (): array => Ciudad::opciones()),
                SelectFilter::make('roles')
                    ->label('Rol')
                    ->relationship('roles', 'etiqueta'),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }
}
