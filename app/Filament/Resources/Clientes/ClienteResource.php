<?php

namespace App\Filament\Resources\Clientes;

use App\Filament\Resources\Clientes\Pages\CreateCliente;
use App\Filament\Resources\Clientes\Pages\EditCliente;
use App\Filament\Resources\Clientes\Pages\ListClientes;
use App\Filament\Resources\Clientes\Pages\ProductosCliente;
use App\Filament\Resources\Clientes\Pages\ViewCliente;
use App\Filament\Resources\Clientes\Schemas\ClienteForm;
use App\Filament\Resources\Clientes\Tables\ClientesTable;
use App\Models\Cliente;
use App\Support\Ciudad;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class ClienteResource extends Resource
{
    protected static ?string $model = Cliente::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static ?string $modelLabel = 'cliente';

    protected static ?string $pluralModelLabel = 'clientes';

    protected static string|\UnitEnum|null $navigationGroup = 'Comercial';

    public static function form(Schema $schema): Schema
    {
        return ClienteForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ClientesTable::configure($table);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->vigentes()->with(['user', 'asesor', 'listaProducto']);
    }

    /** @param  ?Cliente  $record */
    public static function getRecordTitle(?Model $record): string|Htmlable|null
    {
        return $record?->nombre();
    }

    /** @return list<string> */
    public static function getGloballySearchableAttributes(): array
    {
        return ['codigo', 'nombre_comercial', 'ruc', 'user.name', 'user.email'];
    }

    /** @param  Cliente  $record */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return array_filter(['Código' => $record->codigo, 'Ciudad' => Ciudad::nombre($record->user->ciudad)]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListClientes::route('/'),
            'create' => CreateCliente::route('/create'),
            'view' => ViewCliente::route('/{record}'),
            'edit' => EditCliente::route('/{record}/edit'),
            'productos' => ProductosCliente::route('/{record}/productos'),
        ];
    }
}
