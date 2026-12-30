<?php

namespace App\Filament\Resources\ListasPrecios\RelationManagers;

use App\Filament\Resources\Skus\Tables\SkusTable;
use App\Models\Cliente;
use App\Models\ListaPrecio;
use App\Models\Sku;
use App\Models\User;
use App\Support\Catalogo;
use App\Support\Mayusculas;
use App\Support\PrecioConsumidor;
use Filament\Actions\Action;
use Filament\Actions\AttachAction;
use Filament\Actions\DetachAction;
use Filament\Actions\DetachBulkAction;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Livewire\Attributes\On;

/** Los SKU de una lista con su precio final. En "Ver precios" sale sin el desglose y sin poder cambiar nada. */
class SkusRelationManager extends RelationManager
{
    protected static string $relationship = 'skus';

    protected static ?string $inverseRelationship = 'listasPrecios';

    protected static ?string $title = 'Precios';

    /** Se piden permisos de listas, no de SKU: quien solo ve listas también debe ver sus precios. */
    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return auth()->user()->can('view', $ownerRecord);
    }

    #[On('lista-guardada')]
    public function actualizar(): void
    {
        $this->lista()->refresh();
        $this->resetTableFiltersForm();
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading(fn (): string => ($franquiciado = $this->franquiciado()) === null ? 'Precios' : "Precios de {$franquiciado->nombre()}")
            ->recordTitle(fn (Sku $record): string => "{$record->codigo} · {$record->nombre}")
            ->modelLabel('SKU')
            ->pluralModelLabel('SKU')
            ->description(fn (): ?string => $this->isReadOnly() ? null : 'Quitar un SKU lo saca solo de esta lista: no lo borra ni lo desactiva. Los SKU inactivos no aparecen.')
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->activos()->with(['datosCategoria', 'datosPresentacion']))
            ->columns([
                SkusTable::columnaFoto(),
                TextColumn::make('codigo')->label('Código')->searchable()->sortable()->visibleFrom('md'),
                TextColumn::make('nombre')
                    ->label('Producto')
                    ->description(fn (Sku $record): ?string => $record->datosPresentacion?->nombre)
                    ->searchable(query: Mayusculas::buscar('nombre'))
                    ->sortable()
                    ->wrap(),
                TextColumn::make('pvp_base')
                    ->label('PVP con IVA')
                    ->state(fn (Sku $record): ?string => SkusTable::total($record->precioConIva()))
                    ->placeholder('—')
                    ->visible(fn (): bool => ! $this->isReadOnly())
                    ->alignEnd(),
                TextColumn::make('volumen')
                    ->label('Volumen')
                    ->state(fn (Sku $record): ?string => ($volumen = $record->peso()) === null ? null : SkusTable::numero($volumen))
                    ->description(fn (Sku $record): ?string => User::veAvisosDeIt() && $record->datosPresentacion?->volumen_por_revisar ? 'Por revisar' : null)
                    ->placeholder('—')
                    ->visible(fn (): bool => ! $this->isReadOnly())
                    ->alignEnd(),
                TextColumn::make('flete')
                    ->label('Flete')
                    ->state(fn (Sku $record): ?string => SkusTable::dinero(PrecioConsumidor::flete($record, $this->franquiciado())))
                    ->description(fn (Sku $record): ?string => SkusTable::factorFlete($record))
                    ->placeholder('—')
                    ->visible(fn (): bool => ! $this->isReadOnly())
                    ->alignEnd(),
                TextColumn::make('precio_final')
                    ->label('Precio final')
                    ->state(fn (Sku $record): string => PrecioConsumidor::loQueFalta($record, $this->franquiciado()) ?? SkusTable::total(PrecioConsumidor::total($record, $this->franquiciado())))
                    ->badge(fn (Sku $record): bool => PrecioConsumidor::loQueFalta($record, $this->franquiciado()) !== null)
                    ->color(fn (Sku $record): ?string => PrecioConsumidor::loQueFalta($record, $this->franquiciado()) === null ? null : 'warning')
                    ->weight('bold')
                    ->alignEnd(),
            ])
            ->defaultSort(fn (Builder $query): Builder => $query->ordenados())
            ->filters([
                SelectFilter::make('franquiciado')
                    ->label('Franquiciado')
                    ->options(fn (): array => $this->franquiciados()->map(fn (Cliente $cliente): string => $cliente->nombre().' · '
                        .($cliente->flete_por_kilo === null ? 'sin flete' : SkusTable::dinero((float) $cliente->flete_por_kilo).' por kilo'))->all())
                    ->default(fn (): ?int => $this->franquiciados()->keys()->first())
                    ->selectablePlaceholder(false)
                    ->searchable()
                    // No filtra los SKU: elige con qué flete se calculan los precios.
                    ->query(fn (Builder $query): Builder => $query)
                    ->indicateUsing(fn (): array => []),
                SelectFilter::make('categoria')->label('Categoría')->options(fn (): array => Catalogo::opciones('categoria')),
                Filter::make('incompletos')
                    ->label('Solo los que no tienen PVP o volumen')
                    ->query(fn (Builder $query): Builder => $query->where(
                        fn (Builder $query): Builder => $query->whereNull('pvp')->orWhereNull('peso_kg'),
                    )),
            ], layout: FiltersLayout::AboveContent)
            ->deferFilters(false)
            ->headerActions([
                Action::make('agregarTodos')
                    ->label(fn (): string => ($faltan = $this->lista()->skusFuera()->count()) === 1 ? 'Agregar el que falta' : "Agregar los {$faltan} que faltan")
                    ->icon(Heroicon::OutlinedPlusCircle)
                    ->color('gray')
                    ->visible(fn (): bool => $this->puedeCambiar() && $this->lista()->skusFuera()->exists())
                    ->requiresConfirmation()
                    ->modalHeading('¿Agregar todos los SKU activos?')
                    ->modalDescription('Se agregan también los que haya quitado antes de esta lista.')
                    ->modalSubmitActionLabel('Agregar todos')
                    ->action(function (): void {
                        $agregados = $this->lista()->agregarTodos();
                        Notification::make()->success()->title("SKU agregados: {$agregados}")->send();
                    }),
                AttachAction::make()
                    ->label('Agregar SKU')
                    ->modalHeading('Agregar SKU a la lista')
                    ->modalSubmitActionLabel('Agregar')
                    ->attachAnother(false)
                    ->multiple()
                    ->preloadRecordSelect()
                    ->recordSelectSearchColumns(['codigo', 'nombre'])
                    ->recordSelectOptionsQuery(fn (Builder $query): Builder => $query->activos()->orderBy('nombre'))
                    ->authorize(fn (): bool => $this->puedeCambiar()),
            ])
            ->recordActions([
                DetachAction::make()
                    ->label('Quitar')
                    ->modalHeading('¿Quitar este SKU de la lista?')
                    ->authorize(fn (): bool => $this->puedeCambiar()),
            ])
            ->toolbarActions([
                DetachBulkAction::make()
                    ->label('Quitar de la lista')
                    ->authorize(fn (): bool => $this->puedeCambiar()),
            ])
            ->emptyStateHeading('Esta lista no tiene SKU')
            ->emptyStateDescription(fn (): ?string => $this->puedeCambiar() ? 'Agréguelos con los botones de arriba.' : null);
    }

    private function puedeCambiar(): bool
    {
        return ! $this->isReadOnly() && auth()->user()->can('update', $this->lista());
    }

    /**
     * Los que se pueden elegir, por nombre; primero los que ya tienen flete.
     *
     * @return Collection<int, Cliente>
     */
    private function franquiciados(): Collection
    {
        return once(fn (): Collection => $this->lista()->franquiciados()->get()
            ->sortBy(fn (Cliente $cliente): array => [$cliente->flete_por_kilo === null, Str::lower($cliente->nombre())])
            ->keyBy('id'));
    }

    private function franquiciado(): ?Cliente
    {
        return $this->franquiciados()->get((int) ($this->getTableFilterState('franquiciado')['value'] ?? 0));
    }

    private function lista(): ListaPrecio
    {
        /** @var ListaPrecio */
        return $this->getOwnerRecord();
    }
}
