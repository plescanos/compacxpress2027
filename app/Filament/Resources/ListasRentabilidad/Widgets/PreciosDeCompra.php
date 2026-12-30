<?php

namespace App\Filament\Resources\ListasRentabilidad\Widgets;

use App\Filament\Resources\ListasRentabilidad\ListaRentabilidadResource;
use App\Filament\Resources\Skus\Tables\SkusTable;
use App\Models\ListaRentabilidad;
use App\Models\Sku;
use App\Support\Catalogo;
use App\Support\Mayusculas;
use App\Support\PrecioCompra;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;

/** Los SKU activos con su precio de compra en una lista. Quien gestiona la rentabilidad cambia aquí el porcentaje de algunos. */
class PreciosDeCompra extends TableWidget
{
    #[Locked]
    public ?ListaRentabilidad $record = null;

    protected int|string|array $columnSpan = 'full';

    protected static bool $isDiscovered = false;

    public static function canView(): bool
    {
        return auth()->user()->can('viewAny', ListaRentabilidad::class);
    }

    #[On('rentabilidad-guardada')]
    public function actualizar(): void
    {
        $this->record->refresh();
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Precios de compra')
            ->description(fn (): ?string => $this->puedeCambiar() ? 'Para dar otro porcentaje a un SKU, use "Cambiar %". Para varios, márquelos primero; el filtro de categoría ayuda a encontrarlos.' : null)
            ->query(fn (): Builder => Sku::query()->activos()->with(['datosCategoria', 'datosPresentacion']))
            ->modelLabel('SKU')
            ->pluralModelLabel('SKU')
            ->columns([
                TextColumn::make('codigo')->label('Código')->searchable()->sortable()->visibleFrom('md'),
                TextColumn::make('nombre')
                    ->label('Producto')
                    ->description(fn (Sku $record): ?string => $record->datosPresentacion?->nombre)
                    ->searchable(query: Mayusculas::buscar('nombre'))
                    ->sortable()
                    ->wrap(),
                TextColumn::make('pvp_sin_iva')
                    ->label('PVP sin IVA')
                    ->state(fn (Sku $record): ?string => SkusTable::total($record->precioSinIva()))
                    ->description(fn (Sku $record): ?string => ($pvp = SkusTable::total($record->precioConIva())) === null ? null : "{$pvp} con IVA")
                    ->placeholder('—')
                    ->alignEnd(),
                TextColumn::make('rentabilidad')
                    ->label('Rentabilidad')
                    ->state(fn (Sku $record): ?string => ($porcentaje = $this->record->porcentajeDe($record)) === null ? null : ListaRentabilidadResource::porcentaje($porcentaje))
                    ->description(fn (Sku $record): ?string => $this->record->porcentajePropio($record) === null ? null : 'Propia de este SKU')
                    ->color(fn (Sku $record): ?string => $this->record->porcentajePropio($record) === null ? null : 'info')
                    ->placeholder('—')
                    ->alignEnd(),
                TextColumn::make('precio_compra')
                    ->label('Precio de compra')
                    ->state(fn (Sku $record): string => PrecioCompra::loQueFalta($record, $this->record) ?? SkusTable::total(PrecioCompra::sinIva($record, $this->record)).' + IVA')
                    ->description(fn (Sku $record): ?string => ($precio = SkusTable::total(PrecioCompra::conIva($record, $this->record))) === null ? null : "{$precio} con IVA")
                    ->badge(fn (Sku $record): bool => PrecioCompra::loQueFalta($record, $this->record) !== null)
                    ->color(fn (Sku $record): ?string => PrecioCompra::loQueFalta($record, $this->record) === null ? null : 'warning')
                    ->weight('bold')
                    ->alignEnd(),
            ])
            ->defaultSort(fn (Builder $query): Builder => $query->ordenados())
            ->filters([
                SelectFilter::make('categoria')->label('Categoría')->options(fn (): array => Catalogo::opciones('categoria')),
                Filter::make('propios')
                    ->label('Solo los que tienen un porcentaje propio')
                    ->query(fn (Builder $query): Builder => $query->whereIn('skus.id', $this->record->excepciones()->select('skus.id'))),
                Filter::make('sin_precio')
                    ->label('Solo los que no tienen PVP')
                    ->query(fn (Builder $query): Builder => $query->whereNull('pvp')),
            ])
            ->recordActions([
                Action::make('cambiar')
                    ->label('Cambiar %')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->authorize(fn (): bool => $this->puedeCambiar())
                    ->modalHeading(fn (Sku $record): string => "Rentabilidad de {$record->nombre}")
                    ->modalWidth('md')
                    ->modalSubmitActionLabel('Guardar')
                    ->fillForm(fn (Sku $record): array => ['porcentaje' => $this->record->porcentajePropio($record)])
                    ->schema([$this->campo()])
                    ->action(fn (Sku $record, array $data) => $this->poner([$record->id], $data['porcentaje'])),
            ])
            ->toolbarActions([
                BulkAction::make('cambiarVarios')
                    ->label('Cambiar % de los marcados')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->authorize(fn (): bool => $this->puedeCambiar())
                    ->modalHeading('Rentabilidad de los SKU marcados')
                    ->modalWidth('md')
                    ->modalSubmitActionLabel('Guardar')
                    ->schema([$this->campo()])
                    ->deselectRecordsAfterCompletion()
                    ->action(fn (Collection $records, array $data) => $this->poner($records->modelKeys(), $data['porcentaje'])),
            ])
            ->emptyStateHeading('No hay SKU activos');
    }

    private function campo(): mixed
    {
        return ListaRentabilidadResource::campoPorcentaje('porcentaje')
            ->label('Porcentaje propio')
            ->placeholder(fn (): string => $this->record->porcentaje === null ? 'General: por definir' : 'General: '.ListaRentabilidadResource::porcentaje((float) $this->record->porcentaje))
            ->helperText('Vale solo en esta lista. Déjelo vacío para usar el general.');
    }

    /** @param  list<int>  $ids */
    private function poner(array $ids, string|float|int|null $porcentaje): void
    {
        $this->record->ponerPorcentaje($ids, blank($porcentaje) ? null : (float) $porcentaje);
        Notification::make()->success()->title('Precio de compra actualizado')->send();
    }

    private function puedeCambiar(): bool
    {
        return auth()->user()->can('update', $this->record);
    }
}
