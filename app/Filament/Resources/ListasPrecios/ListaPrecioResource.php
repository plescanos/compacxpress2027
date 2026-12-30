<?php

namespace App\Filament\Resources\ListasPrecios;

use App\Enums\EstadoLista;
use App\Filament\Forms\Aviso;
use App\Filament\Forms\CampoCiudad;
use App\Filament\Resources\Clientes\ClienteResource;
use App\Filament\Resources\ListasPrecios\Pages\CreateListaPrecio;
use App\Filament\Resources\ListasPrecios\Pages\EditListaPrecio;
use App\Filament\Resources\ListasPrecios\Pages\ListListasPrecios;
use App\Filament\Resources\ListasPrecios\Pages\ViewListaPrecio;
use App\Filament\Resources\ListasPrecios\RelationManagers\SkusRelationManager;
use App\Models\Cliente;
use App\Models\ListaPrecio;
use App\Support\Ciudad;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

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
            ...self::avisos(),
            Section::make('Datos de la lista')
                ->description('Para el consumidor final, el que compra a los franquiciados. Precio final = PVP con IVA + (volumen del SKU × flete por kilo del franquiciado). Por ejemplo: $32.00 + (20 × $0.15) = $35.00. Si el SKU tiene un factor de flete distinto de 1, el flete se multiplica por él; con 0 no paga flete.')
                ->columns(2)
                ->schema([
                    TextInput::make('nombre')
                        ->label('Nombre')
                        ->required()
                        ->maxLength(100)
                        ->unique(ignoreRecord: true)
                        ->placeholder('Quito')
                        ->helperText('Cómo se llamará la lista.'),
                    CampoCiudad::make('ciudad')
                        ->helperText('Los precios se calculan con el flete de los franquiciados activos de esta ciudad. Vacía: los de todas.'),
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

    /**
     * Lo que impide calcular los precios, y dónde se arregla.
     *
     * @return list<Aviso>
     */
    public static function avisos(): array
    {
        $sinFlete = fn (?ListaPrecio $record): Collection => $record?->franquiciados()->whereNull('flete_por_kilo')->get() ?? collect();
        $irAClientes = fn (string $nombre): Action => Action::make($nombre)
            ->label('Ir a Clientes')
            ->visible(fn (): bool => ClienteResource::canViewAny())
            ->url(fn (): string => ClienteResource::getUrl());

        return [
            Aviso::make('No hay franquiciados activos en esta ciudad')
                ->description('El flete sale de la ficha de cada franquiciado. En Clientes, revise que tengan el tipo Franquiciado, esta ciudad y el estado Activo.')
                ->visible(fn (?ListaPrecio $record): bool => $record?->franquiciados()->doesntExist() ?? false)
                ->actions([$irAClientes('irAClientes')]),
            Aviso::make('Hay franquiciados sin flete por kilo')
                ->description(fn (?ListaPrecio $record): string => 'No se pueden calcular los precios de: '
                    .$sinFlete($record)->map(fn (Cliente $cliente): string => $cliente->nombre())->join(', ', ' y ')
                    .'. Escriba el flete en su ficha, en Clientes. Si no se le cobra transporte, escriba 0.')
                ->visible(fn (?ListaPrecio $record): bool => $sinFlete($record)->isNotEmpty())
                ->actions([$irAClientes('completarFletes')]),
        ];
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
                TextColumn::make('franquiciados')
                    ->label('Franquiciados')
                    ->state(fn (ListaPrecio $record): int => $record->franquiciados()->count())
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
