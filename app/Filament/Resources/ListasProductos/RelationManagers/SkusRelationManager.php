<?php

namespace App\Filament\Resources\ListasProductos\RelationManagers;

use App\Enums\ClientType;
use App\Filament\Resources\ListasProductos\ListaProductoResource;
use App\Filament\Resources\Skus\Tables\SkusTable;
use App\Models\ListaProducto;
use App\Models\Sku;
use App\Support\Catalogo;
use App\Support\Mayusculas;
use Filament\Actions\Action;
use Filament\Actions\AttachAction;
use Filament\Actions\BulkAction;
use Filament\Actions\DetachAction;
use Filament\Actions\DetachBulkAction;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection as Lista;

/** Los SKU de una lista, con el factor de flete que tienen en ella. */
class SkusRelationManager extends RelationManager
{
    protected static string $relationship = 'skus';

    protected static ?string $inverseRelationship = 'listasProductos';

    protected static ?string $title = 'Productos';

    /** @var ?Lista<int, ClientType> leídos una vez por petición, porque la tabla los pide en cada fila */
    private ?Lista $tipos = null;

    private ?int $noCorresponden = null;

    /** @var ?Lista<int, int> */
    private ?Lista $permitidos = null;

    /** Se piden permisos de listas, no de SKU: quien solo ve listas también debe ver sus productos. */
    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return auth()->user()->can('view', $ownerRecord);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitle(fn (Sku $record): string => "{$record->codigo} · {$record->nombre}")
            ->modelLabel('SKU')
            ->pluralModelLabel('SKU')
            ->description(fn (): ?string => $this->puedeCambiar() ? 'Quitar un SKU lo saca solo de esta lista: no lo borra ni lo desactiva. Los SKU inactivos no aparecen.' : null)
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->activos()->with(['datosCategoria', 'datosPresentacion', 'datosArmado']))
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
                    ->alignEnd(),
                TextColumn::make('factor')
                    ->label('Factor de flete')
                    ->state(fn (Sku $record): string => SkusTable::numero((float) ($record->pivot->factor_flete ?? $record->factor_flete)))
                    ->description(fn (Sku $record): ?string => $record->pivot->factor_flete === null ? null : 'Propio de esta lista')
                    ->color(fn (Sku $record): ?string => $record->pivot->factor_flete === null ? null : 'info')
                    ->alignEnd(),
                SkusTable::columnaNoCorresponde(fn (): Lista => $this->tipos(), fn (): int => $this->cuantosNoCorresponden(), fn (): Lista => $this->permitidos()),
            ])
            ->defaultSort(fn (Builder $query): Builder => $query->ordenados())
            ->filters([
                SelectFilter::make('categoria')->label('Categoría')->options(fn (): array => Catalogo::opciones('categoria')),
                Filter::make('factor_propio')
                    ->label('Solo los que tienen un factor propio')
                    ->query(fn (Builder $query): Builder => $query->whereNotNull('lista_producto_sku.factor_flete')),
                SkusTable::filtroNoCorresponde(fn (): Lista => $this->tipos(), fn (): int => $this->cuantosNoCorresponden(), fn (): Lista => $this->permitidos()),
            ])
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
                Action::make('cambiarFactor')
                    ->label('Cambiar factor')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->authorize(fn (): bool => $this->puedeCambiar())
                    ->modalHeading(fn (Sku $record): string => "Factor de flete de {$record->nombre}")
                    ->modalWidth(Width::Medium)
                    ->modalSubmitActionLabel('Guardar')
                    ->fillForm(fn (Sku $record): array => ['factor_flete' => $record->pivot->factor_flete === null ? null : (float) $record->pivot->factor_flete])
                    ->schema(fn (Sku $record): array => [
                        ListaProductoResource::campoFactor('Vale para todos los clientes de esta lista. Déjelo vacío para usar el del SKU ('.SkusTable::numero((float) $record->factor_flete).').'),
                    ])
                    ->action(fn (Sku $record, array $data) => $this->poner([$record->id], $data['factor_flete'])),
                DetachAction::make()
                    ->label('Quitar')
                    ->modalHeading('¿Quitar este SKU de la lista?')
                    ->authorize(fn (): bool => $this->puedeCambiar()),
            ])
            ->toolbarActions([
                BulkAction::make('cambiarFactorVarios')
                    ->label('Cambiar factor de los marcados')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->authorize(fn (): bool => $this->puedeCambiar())
                    ->modalHeading('Factor de flete de los SKU marcados')
                    ->modalWidth(Width::Medium)
                    ->modalSubmitActionLabel('Guardar')
                    ->schema([ListaProductoResource::campoFactor('Vale para todos los clientes de esta lista. Déjelo vacío para que cada uno use el de su SKU.')])
                    ->deselectRecordsAfterCompletion()
                    ->action(fn (Collection $records, array $data) => $this->poner($records->modelKeys(), $data['factor_flete'])),
                DetachBulkAction::make()
                    ->label('Quitar de la lista')
                    ->authorize(fn (): bool => $this->puedeCambiar()),
            ])
            ->emptyStateHeading('Esta lista no tiene SKU')
            ->emptyStateDescription(fn (): ?string => $this->puedeCambiar() ? 'Agréguelos con los botones de arriba.' : null);
    }

    /** @param  list<int>  $ids */
    private function poner(array $ids, string|float|int|null $factor): void
    {
        $this->lista()->ponerFactor($ids, blank($factor) ? null : (float) $factor);
        Notification::make()->success()->title('Factor de flete actualizado')->send();
    }

    /** @return Lista<int, ClientType> */
    private function tipos(): Lista
    {
        return $this->tipos ??= $this->lista()->tiposDeCliente();
    }

    /** @return Lista<int, int> */
    private function permitidos(): Lista
    {
        return $this->permitidos ??= $this->lista()->permitidosATodos();
    }

    private function cuantosNoCorresponden(): int
    {
        return $this->noCorresponden ??= $this->tipos()->isEmpty() ? 0 : $this->lista()->skus()->activos()->conAvisoPara($this->tipos())->whereNotIn('skus.id', $this->permitidos())->count();
    }

    private function puedeCambiar(): bool
    {
        return ! $this->isReadOnly() && auth()->user()->can('update', $this->lista());
    }

    private function lista(): ListaProducto
    {
        /** @var ListaProducto */
        return $this->getOwnerRecord();
    }
}
