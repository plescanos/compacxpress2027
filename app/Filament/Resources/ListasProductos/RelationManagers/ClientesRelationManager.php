<?php

namespace App\Filament\Resources\ListasProductos\RelationManagers;

use App\Filament\Resources\Clientes\ClienteResource;
use App\Models\Cliente;
use App\Support\Ciudad;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/** Los clientes que comparten la lista. Cada cliente tiene una sola: al agregarlo aquí deja la anterior. */
class ClientesRelationManager extends RelationManager
{
    protected static string $relationship = 'clientes';

    protected static ?string $title = 'Clientes';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return auth()->user()->can('viewAny', Cliente::class);
    }

    public function table(Table $table): Table
    {
        return $table
            ->modelLabel('cliente')
            ->pluralModelLabel('clientes')
            ->description('Todos ellos ven los productos de esta lista, más las excepciones que tenga cada uno.')
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->vigentes()->with('user'))
            ->columns([
                TextColumn::make('codigo')->label('Código')->placeholder('—')->searchable()->sortable(),
                TextColumn::make('nombre_comercial')->label('Cliente')->state(fn (Cliente $record): string => $record->nombre())->searchable()->wrap(),
                TextColumn::make('user.tipo_cliente')->label('Tipo')->badge()->placeholder('Sin asignar'),
                TextColumn::make('user.ciudad')->label('Ciudad')->placeholder('—')->formatStateUsing(fn (string $state): ?string => Ciudad::nombre($state)),
                TextColumn::make('excepciones_count')
                    ->label('Excepciones')
                    ->counts('excepciones')
                    ->alignEnd(),
            ])
            ->defaultSort('nombre_comercial')
            ->headerActions([
                Action::make('asignar')
                    ->label('Agregar clientes')
                    ->icon(Heroicon::OutlinedPlusCircle)
                    ->authorize(fn (): bool => $this->puedeCambiar())
                    ->modalHeading('Agregar clientes a la lista')
                    ->modalSubmitActionLabel('Agregar')
                    ->schema([
                        Select::make('clientes')
                            ->label('Clientes')
                            ->multiple()
                            ->required()
                            ->searchable()
                            ->options(fn (): array => $this->porAgregar())
                            ->helperText('Cada cliente tiene una sola lista. Si ya tiene otra, dice cuál, y esta la reemplaza.'),
                    ])
                    ->action(fn (array $data) => $this->asignar($data['clientes'], $this->getOwnerRecord()->getKey(), 'Clientes agregados')),
            ])
            ->recordActions([
                Action::make('productos')
                    ->label('Productos y precios')
                    ->icon(Heroicon::OutlinedCurrencyDollar)
                    ->url(fn (Cliente $record): string => ClienteResource::getUrl('productos', ['record' => $record])),
                Action::make('quitar')
                    ->label('Quitar')
                    ->icon(Heroicon::XMark)
                    ->color('danger')
                    ->authorize(fn (): bool => $this->puedeCambiar())
                    ->requiresConfirmation()
                    ->modalHeading('¿Quitar la lista a este cliente?')
                    ->modalDescription('Se quedará sin productos, salvo los que le haya agregado solo a él, hasta que le asigne otra.')
                    ->action(fn (Cliente $record) => $this->asignar([$record->id], null, 'Cliente sin lista')),
            ])
            ->toolbarActions([
                BulkAction::make('quitarVarios')
                    ->label('Quitar la lista a los marcados')
                    ->color('danger')
                    ->authorize(fn (): bool => $this->puedeCambiar())
                    ->requiresConfirmation()
                    ->deselectRecordsAfterCompletion()
                    ->action(fn (Collection $records) => $this->asignar($records->modelKeys(), null, 'Clientes sin lista')),
            ])
            ->emptyStateHeading('Ningún cliente tiene esta lista')
            ->emptyStateDescription(fn (): ?string => $this->puedeCambiar() ? 'Asígnela con "Agregar clientes".' : null);
    }

    /** @return array<int, string> clientes que no tienen esta lista, con la que tienen ahora */
    private function porAgregar(): array
    {
        return Cliente::query()->vigentes()->with(['user', 'listaProducto'])
            ->where(fn (Builder $query): Builder => $query->whereNull('lista_producto_id')->orWhere('lista_producto_id', '!=', $this->getOwnerRecord()->getKey()))
            ->get()
            ->mapWithKeys(fn (Cliente $cliente): array => [$cliente->id => implode(' · ', array_filter([
                $cliente->nombre(), $cliente->codigo, $cliente->listaProducto === null ? null : "hoy tiene {$cliente->listaProducto->nombre}",
            ]))])
            ->sort()
            ->all();
    }

    /** @param  list<int|string>  $clientes */
    private function asignar(array $clientes, ?int $lista, string $mensaje): void
    {
        Cliente::query()->whereKey($clientes)->update(['lista_producto_id' => $lista]);
        Notification::make()->success()->title($mensaje)->send();
    }

    private function puedeCambiar(): bool
    {
        return ! $this->isReadOnly() && auth()->user()->can('update', $this->getOwnerRecord()) && auth()->user()->can('clientes.gestionar');
    }
}
