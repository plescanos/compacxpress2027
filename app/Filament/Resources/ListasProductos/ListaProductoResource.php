<?php

namespace App\Filament\Resources\ListasProductos;

use App\Enums\EstadoLista;
use App\Filament\Forms\Aviso;
use App\Filament\Resources\ListasProductos\Pages\CargarListaProductos;
use App\Filament\Resources\ListasProductos\Pages\CreateListaProducto;
use App\Filament\Resources\ListasProductos\Pages\EditListaProducto;
use App\Filament\Resources\ListasProductos\Pages\ListListasProductos;
use App\Filament\Resources\ListasProductos\Pages\ViewListaProducto;
use App\Filament\Resources\ListasProductos\RelationManagers\ClientesRelationManager;
use App\Filament\Resources\ListasProductos\RelationManagers\SkusRelationManager;
use App\Models\ListaProducto;
use App\Models\Sku;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ListaProductoResource extends Resource
{
    protected static ?string $model = ListaProducto::class;

    protected static ?string $slug = 'listas-de-productos';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static ?string $modelLabel = 'lista de productos';

    protected static ?string $pluralModelLabel = 'listas de productos';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $navigationLabel = 'Listas de productos';

    protected static ?string $breadcrumb = 'Listas de productos';

    protected static ?string $recordTitleAttribute = 'nombre';

    protected static string|\UnitEnum|null $navigationGroup = 'Comercial';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Aviso::make('Esta lista está inactiva')
                ->key('avisoInactiva')
                ->description(fn (?ListaProducto $record): string => 'Sus clientes no ven estos productos ('.($record?->clientes()->count() ?? 0).' la tienen asignada). Actívela o asígneles otra lista.')
                ->visible(fn (Get $get, ?ListaProducto $record): bool => in_array($get('estado'), [EstadoLista::Inactiva, EstadoLista::Inactiva->value], true) && ($record?->clientes()->exists() ?? false)),
            Section::make('Datos de la lista')
                ->description('Varios clientes pueden compartir la misma lista. Lo que cambie aquí cambia para todos ellos. Para cambiar algo a un solo cliente, use el botón "Productos" en Clientes.')
                ->columns(2)
                ->schema([
                    TextInput::make('nombre')
                        ->label('Nombre')
                        ->required()
                        ->maxLength(100)
                        ->unique(ignoreRecord: true)
                        ->placeholder('Franquiciados Quito')
                        ->helperText('Uno que le ayude a saber para quién es.'),
                    Select::make('estado')
                        ->label('Estado')
                        ->options(EstadoLista::class)
                        ->default(EstadoLista::Activa)
                        ->selectablePlaceholder(false)
                        ->live()
                        ->required()
                        ->helperText('Con una lista inactiva, sus clientes no ven estos productos.'),
                    Toggle::make('incluir_todos')
                        ->label('Empezar con todos los SKU activos')
                        ->default(false)
                        ->visibleOn('create')
                        ->columnSpanFull()
                        ->helperText('Después puede quitar los que no van. Apagado: la lista empieza vacía y usted los agrega.'),
                ]),
        ]);
    }

    /** Factor de flete propio, de una lista o de un cliente. Vacío usa el que corresponde sin él. */
    public static function campoFactor(string $ayuda): TextInput
    {
        return TextInput::make('factor_flete')
            ->label('Factor de flete')
            ->numeric()
            ->step(0.001)
            ->minValue(0)
            ->maxValue(Sku::FACTOR_FLETE_MAXIMO)
            ->helperText("1 es el flete normal, 0 es sin flete, 0.5 es la mitad y 2 es el doble. {$ayuda}");
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('nombre')->label('Nombre')->searchable()->sortable(),
                TextColumn::make('skus_count')
                    ->label('SKU')
                    ->counts(['skus' => fn (Builder $query): Builder => $query->activos()])
                    ->alignEnd(),
                TextColumn::make('clientes_count')
                    ->label('Clientes')
                    ->counts(['clientes' => fn (Builder $query): Builder => $query->vigentes()])
                    ->alignEnd(),
                TextColumn::make('estado')->label('Estado')->badge(),
            ])
            ->defaultSort('nombre')
            ->filters([
                SelectFilter::make('estado')->label('Estado')->options(EstadoLista::class),
            ])
            ->recordActions([
                ViewAction::make()
                    ->hidden(fn (ListaProducto $record): bool => auth()->user()->can('update', $record)),
                EditAction::make(),
            ])
            ->emptyStateHeading('Todavía no hay listas de productos')
            ->emptyStateDescription('Cree la primera con "Crear lista de productos" y asígnela a sus clientes.');
    }

    public static function getRelations(): array
    {
        return [SkusRelationManager::class, ClientesRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListListasProductos::route('/'),
            'create' => CreateListaProducto::route('/create'),
            'cargar' => CargarListaProductos::route('/cargar'),
            'view' => ViewListaProducto::route('/{record}'),
            'edit' => EditListaProducto::route('/{record}/edit'),
        ];
    }
}
