<?php

namespace App\Filament\Resources\Skus;

use App\Filament\Resources\Skus\Pages\CargarSkus;
use App\Filament\Resources\Skus\Pages\CreateSku;
use App\Filament\Resources\Skus\Pages\EditSku;
use App\Filament\Resources\Skus\Pages\ListSkus;
use App\Filament\Resources\Skus\Pages\RepararTextos;
use App\Filament\Resources\Skus\Pages\ViewSku;
use App\Filament\Resources\Skus\Schemas\SkuForm;
use App\Filament\Resources\Skus\Tables\SkusTable;
use App\Models\Sku;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class SkuResource extends Resource
{
    protected static ?string $model = Sku::class;

    protected static ?string $slug = 'skus';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCube;

    protected static ?string $modelLabel = 'SKU';

    protected static ?string $pluralModelLabel = 'SKU';

    protected static ?string $recordTitleAttribute = 'nombre';

    protected static string|\UnitEnum|null $navigationGroup = 'Comercial';

    public static function form(Schema $schema): Schema
    {
        return SkuForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return SkusTable::configure($table);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['datosCategoria', 'datosPresentacion', 'datosArmado', 'etiquetas']);
    }

    /** @return list<string> */
    /** También en mayúsculas, como está el nombre: SQLite no reconoce "ó" y "Ó" como la misma letra. */
    public static function getGlobalSearchResults(string $search): Collection
    {
        return parent::getGlobalSearchResults($search)->toBase()
            ->merge(parent::getGlobalSearchResults(Str::upper($search)))
            ->unique('url');
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['codigo', 'nombre', 'etiquetas.nombre'];
    }

    /** @param  Sku  $record */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return array_filter(['Código' => $record->codigo, 'Presentación' => $record->datosPresentacion?->nombre]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSkus::route('/'),
            'create' => CreateSku::route('/create'),
            'cargar' => CargarSkus::route('/cargar'),
            'reparar-textos' => RepararTextos::route('/reparar-textos'),
            'view' => ViewSku::route('/{record}'),
            'edit' => EditSku::route('/{record}/edit'),
        ];
    }
}
