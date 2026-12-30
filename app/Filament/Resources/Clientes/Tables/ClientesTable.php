<?php

namespace App\Filament\Resources\Clientes\Tables;

use App\Enums\ClientType;
use App\Enums\UserStatus;
use App\Filament\Resources\Clientes\ClienteResource;
use App\Models\Cliente;
use App\Models\ListaProducto;
use App\Models\User;
use App\Support\Ciudad;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ClientesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('codigo')
                    ->label('Código')
                    ->placeholder('—')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('nombre_comercial')
                    ->label('Cliente')
                    ->state(fn (Cliente $record): string => $record->nombre())
                    ->description(fn (Cliente $record): string => $record->user->email)
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where(
                        fn (Builder $query): Builder => $query
                            ->whereLike('nombre_comercial', "%{$search}%")
                            ->orWhereHas('user', fn (Builder $query): Builder => $query->where(
                                fn (Builder $query): Builder => $query
                                    ->whereLike('name', "%{$search}%")
                                    ->orWhereLike('email', "%{$search}%")
                            ))
                    ))
                    ->sortable(query: fn (Builder $query, string $direction): Builder => self::ordenarPorNombre($query, $direction))
                    ->wrap(),
                TextColumn::make('ruc')
                    ->label('RUC')
                    ->placeholder('—')
                    ->searchable(),
                TextColumn::make('user.tipo_cliente')
                    ->label('Tipo')
                    ->badge()
                    ->placeholder('Sin asignar'),
                TextColumn::make('user.ciudad')
                    ->label('Ciudad')
                    ->placeholder('—')
                    ->formatStateUsing(fn (string $state): ?string => Ciudad::nombre($state))
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereHas('user', fn (Builder $query): Builder => $query->whereLike('ciudad', '%'.(Ciudad::slug($search) ?? $search).'%')))
                    ->sortable(),
                TextColumn::make('asesor.name')
                    ->label('Asesor')
                    ->placeholder('Sin asignar')
                    ->sortable(),
                TextColumn::make('listaProducto.nombre')
                    ->label('Lista de productos')
                    ->placeholder('Sin lista')
                    ->toggleable(),
                TextColumn::make('telefono')
                    ->label('Teléfono')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('user.status')
                    ->label('Estado')
                    ->badge(),
            ])
            ->defaultSort(fn (Builder $query): Builder => self::ordenarPorNombre($query, 'asc'))
            ->filters([
                SelectFilter::make('status')
                    ->label('Estado')
                    ->options(UserStatus::class)
                    ->query(fn (Builder $query, array $data): Builder => self::filtrarUsuario($query, 'status', $data['value'])),
                SelectFilter::make('tipo_cliente')
                    ->label('Tipo de cliente')
                    ->options(ClientType::class)
                    ->query(fn (Builder $query, array $data): Builder => self::filtrarUsuario($query, 'tipo_cliente', $data['value'])),
                SelectFilter::make('ciudad')
                    ->label('Ciudad')
                    ->options(fn (): array => Ciudad::opciones())
                    ->query(fn (Builder $query, array $data): Builder => self::filtrarUsuario($query, 'ciudad', $data['value'])),
                SelectFilter::make('lista_producto_id')
                    ->label('Lista de productos')
                    ->options(fn (): array => ['ninguna' => 'Sin lista'] + ListaProducto::query()->orderBy('nombre')->pluck('nombre', 'id')->all())
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value']) {
                        null, '' => $query,
                        'ninguna' => $query->whereNull('lista_producto_id'),
                        default => $query->where('lista_producto_id', $data['value']),
                    }),
                SelectFilter::make('asesor_id')
                    ->label('Asesor')
                    ->options(fn (): array => ['ninguno' => 'Sin asignar'] + User::query()
                        ->whereIn('id', Cliente::query()->select('asesor_id'))
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all())
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value']) {
                        null, '' => $query,
                        'ninguno' => $query->whereNull('asesor_id'),
                        default => $query->where('asesor_id', $data['value']),
                    }),
            ])
            ->recordActions([
                Action::make('productos')
                    ->label('Productos')
                    ->tooltip('Productos y precios')
                    ->icon(Heroicon::OutlinedCurrencyDollar)
                    ->url(fn (Cliente $record): string => ClienteResource::getUrl('productos', ['record' => $record])),
                ViewAction::make()
                    ->hidden(fn (Cliente $record): bool => auth()->user()->can('update', $record)),
                EditAction::make(),
            ]);
    }

    private static function filtrarUsuario(Builder $query, string $columna, ?string $valor): Builder
    {
        return $query->when(
            filled($valor),
            fn (Builder $query): Builder => $query->whereHas('user', fn (Builder $query): Builder => $query->where($columna, $valor)),
        );
    }

    /** Ordena por lo que se ve en la columna: el nombre comercial o, si falta, el del usuario. */
    private static function ordenarPorNombre(Builder $query, string $direction): Builder
    {
        $nombreUsuario = User::query()->select('name')->whereColumn('users.id', 'clientes.user_id');

        return $query->orderByRaw(
            "lower(coalesce(nullif(clientes.nombre_comercial, ''), ({$nombreUsuario->toRawSql()}))) ".($direction === 'desc' ? 'desc' : 'asc'),
        );
    }
}
