<?php

namespace App\Filament\Resources\ListasPrecios;

use App\Enums\EstadoLista;
use App\Filament\Forms\Aviso;
use App\Filament\Forms\CampoCiudad;
use App\Filament\Resources\ListasPrecios\Pages\CreateListaPrecio;
use App\Filament\Resources\ListasPrecios\Pages\EditListaPrecio;
use App\Filament\Resources\ListasPrecios\Pages\ListListasPrecios;
use App\Filament\Resources\ListasPrecios\Pages\ViewListaPrecio;
use App\Filament\Resources\ListasPrecios\RelationManagers\SkusRelationManager;
use App\Filament\Resources\Skus\Tables\SkusTable;
use App\Models\ListaPrecio;
use App\Support\Ciudad;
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

class ListaPrecioResource extends Resource
{
    protected static ?string $model = ListaPrecio::class;

    protected static ?string $slug = 'listas-de-precios';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCurrencyDollar;

    protected static ?string $modelLabel = 'lista de precios';

    protected static ?string $pluralModelLabel = 'listas de precios';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $navigationLabel = 'Listas de precios';

    protected static ?string $breadcrumb = 'Listas de precios';

    protected static ?string $recordTitleAttribute = 'nombre';

    protected static string|\UnitEnum|null $navigationGroup = 'Comercial';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Aviso::make('Falta el flete por kilo')
                ->description('Sin él no se puede calcular el precio final de la lista. Escríbalo abajo y guarde. Si no se cobra transporte, escriba 0.')
                ->visible(fn (Get $get, string $operation): bool => $operation === 'edit' && blank($get('flete_por_kilo'))),
            Section::make('Datos de la lista')
                ->description('Para el consumidor final, el que compra a los franquiciados. Precio final = PVP con IVA + (volumen × flete por kilo). Por ejemplo: $32.00 + (20 × $0.15) = $35.00.')
                ->columns(2)
                ->schema([
                    TextInput::make('nombre')
                        ->label('Nombre')
                        ->required()
                        ->maxLength(100)
                        ->unique(ignoreRecord: true)
                        ->placeholder('Quito')
                        ->helperText('La ciudad o el local para el que son estos precios.'),
                    CampoCiudad::make('ciudad'),
                    TextInput::make('flete_por_kilo')
                        ->label('Flete por kilo')
                        ->numeric()
                        ->prefix('$')
                        ->step(0.001)
                        ->minValue(0)
                        ->maxValue(99999.999)
                        ->live(onBlur: true)
                        ->helperText('Se multiplica por el volumen de cada SKU. Es propio de esta lista: no cambia el flete que tiene cada cliente. Al guardarlo cambian todos los precios de abajo.'),
                    Select::make('estado')
                        ->label('Estado')
                        ->options(EstadoLista::class)
                        ->default(EstadoLista::Activa)
                        ->selectablePlaceholder(false)
                        ->required(),
                    Toggle::make('incluir_todos')
                        ->label('Incluir todos los SKU activos')
                        ->default(true)
                        ->visibleOn('create')
                        ->columnSpanFull()
                        ->helperText('Después puede quitar los que no se venden ahí. Apagado: la lista empieza vacía y usted los agrega.'),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('nombre')->label('Nombre')->searchable()->sortable(),
                TextColumn::make('ciudad')
                    ->label('Ciudad')
                    ->formatStateUsing(fn (?string $state): ?string => Ciudad::nombre($state))
                    ->placeholder('—')
                    ->sortable(),
                TextColumn::make('flete_por_kilo')
                    ->label('Flete por kilo')
                    ->badge(fn (ListaPrecio $record): bool => $record->flete_por_kilo === null)
                    ->color(fn (ListaPrecio $record): ?string => $record->flete_por_kilo === null ? 'warning' : null)
                    ->state(fn (ListaPrecio $record): string => $record->flete_por_kilo === null ? 'Falta el flete' : SkusTable::dinero((float) $record->flete_por_kilo))
                    ->alignEnd(),
                TextColumn::make('skus_count')
                    ->label('SKU')
                    ->counts(['skus' => fn (Builder $query): Builder => $query->activos()])
                    ->alignEnd(),
                TextColumn::make('estado')->label('Estado')->badge(),
            ])
            ->defaultSort('nombre')
            ->filters([
                SelectFilter::make('estado')->label('Estado')->options(EstadoLista::class),
            ])
            ->recordActions([
                ViewAction::make()->label('Ver precios'),
                EditAction::make(),
            ])
            ->emptyStateHeading('Todavía no hay listas de precios')
            ->emptyStateDescription('Cree la primera con "Crear lista de precios".');
    }

    public static function getRelations(): array
    {
        return [SkusRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListListasPrecios::route('/'),
            'create' => CreateListaPrecio::route('/create'),
            'view' => ViewListaPrecio::route('/{record}'),
            'edit' => EditListaPrecio::route('/{record}/edit'),
        ];
    }
}
