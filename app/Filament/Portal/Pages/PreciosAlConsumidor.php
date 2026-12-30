<?php

namespace App\Filament\Portal\Pages;

use App\Enums\ClientType;
use App\Filament\Resources\Skus\Tables\SkusTable;
use App\Models\Cliente;
use App\Models\Sku;
use App\Support\Catalogo;
use App\Support\Mayusculas;
use App\Support\PrecioConsumidor;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Lo que el franquiciado consulta cuando le preguntan cuánto cuesta un producto: solo el precio final, con su propio flete. */
class PreciosAlConsumidor extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'lista-de-precios';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCurrencyDollar;

    protected static ?string $navigationLabel = 'Lista de precios';

    protected static ?string $title = 'Lista de precios';

    public static function canAccess(): bool
    {
        return auth()->user()?->tipo_cliente === ClientType::Franquiciado && auth()->user()->cliente !== null;
    }

    public function getSubheading(): string
    {
        return 'Precios para sus clientes, con IVA y transporte incluidos, al '.now()->format('d/m/Y').'. No son los precios a los que usted compra a Compac.';
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => $this->cliente()->productos()->with(['datosCategoria', 'datosPresentacion']))
            ->columns([
                SkusTable::columnaFoto(),
                TextColumn::make('codigo')->label('Código')->searchable()->sortable()->visibleFrom('md'),
                TextColumn::make('nombre')
                    ->label('Producto')
                    ->description(fn (Sku $record): ?string => $record->datosPresentacion?->nombre)
                    ->searchable(query: Mayusculas::buscar('nombre'))
                    ->sortable()
                    ->wrap(),
                TextColumn::make('precio')
                    ->label('Precio')
                    ->state(fn (Sku $record): ?string => SkusTable::total(PrecioConsumidor::total($record, $this->cliente())))
                    ->placeholder('Consulte a Compac')
                    ->weight('bold')
                    ->alignEnd(),
            ])
            ->defaultSort(fn (Builder $query): Builder => $query->ordenados())
            ->filters([
                SelectFilter::make('categoria')->label('Categoría')->options(fn (): array => Catalogo::opciones('categoria')),
            ])
            ->emptyStateHeading(fn (): string => $this->cliente()->productos()->exists() ? 'No se encontraron productos' : 'Todavía no tiene productos asignados')
            ->emptyStateDescription(fn (): ?string => $this->cliente()->productos()->exists() ? null : 'Pídalos a su asesor de Compac.');
    }

    private function cliente(): Cliente
    {
        return auth()->user()->cliente;
    }
}
