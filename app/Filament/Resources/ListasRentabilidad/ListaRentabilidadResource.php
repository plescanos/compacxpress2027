<?php

namespace App\Filament\Resources\ListasRentabilidad;

use App\Enums\ClientType;
use App\Enums\EstadoLista;
use App\Filament\Forms\Aviso;
use App\Filament\Resources\ListasRentabilidad\Pages\CreateListaRentabilidad;
use App\Filament\Resources\ListasRentabilidad\Pages\EditListaRentabilidad;
use App\Filament\Resources\ListasRentabilidad\Pages\ListListasRentabilidad;
use App\Filament\Resources\ListasRentabilidad\Pages\ViewListaRentabilidad;
use App\Filament\Resources\Skus\Tables\SkusTable;
use App\Models\ListaRentabilidad;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class ListaRentabilidadResource extends Resource
{
    protected static ?string $model = ListaRentabilidad::class;

    protected static ?string $slug = 'gestion-de-rentabilidad';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptPercent;

    protected static ?string $modelLabel = 'lista de rentabilidad';

    protected static ?string $pluralModelLabel = 'listas de rentabilidad';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $navigationLabel = 'Gestión de rentabilidad';

    protected static ?string $breadcrumb = 'Gestión de rentabilidad';

    protected static ?string $recordTitleAttribute = 'nombre';

    protected static string|\UnitEnum|null $navigationGroup = 'Comercial';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Aviso::make('Falta el porcentaje de rentabilidad')
                ->description('Sin él no se puede calcular a cuánto compran estos clientes. Escríbalo abajo y guarde.')
                ->visible(fn (Get $get, string $operation): bool => $operation === 'edit' && blank($get('porcentaje'))),
            Section::make('Datos de la lista')
                ->description('Para el intermediario, el que compra a la empresa. Precio de compra = PVP sin IVA − rentabilidad. Por ejemplo, con 30 %: $10.00 − $3.00 = $7.00, más IVA. No incluye flete.')
                ->columns(2)
                ->schema([
                    TextInput::make('nombre')
                        ->label('Nombre')
                        ->required()
                        ->maxLength(100)
                        ->unique(ignoreRecord: true),
                    self::campoPorcentaje('porcentaje')
                        ->label('Rentabilidad general')
                        ->live(onBlur: true)
                        ->helperText('Se aplica a todos los SKU, menos a los que tengan un porcentaje propio en la tabla de abajo.'),
                    Select::make('tipo_cliente')
                        ->label('Tipo de cliente')
                        ->options(ClientType::class)
                        ->unique(ignoreRecord: true)
                        ->validationMessages(['unique' => 'Ese tipo de cliente ya tiene su lista general.'])
                        ->placeholder('Ninguno: se asigna cliente por cliente')
                        ->helperText('La usan todos los clientes de este tipo, salvo los que tengan otra asignada en su ficha.'),
                    Select::make('estado')
                        ->label('Estado')
                        ->options(EstadoLista::class)
                        ->default(EstadoLista::Activa)
                        ->selectablePlaceholder(false)
                        ->required()
                        ->helperText('Si la desactiva, los clientes que la tienen asignada pasan a la general de su tipo.'),
                ]),
        ]);
    }

    /** Hasta 99.99: con 100 el precio sería cero. */
    public static function campoPorcentaje(string $nombre): TextInput
    {
        return TextInput::make($nombre)
            ->numeric()
            ->suffix('%')
            ->step(0.01)
            ->minValue(0)
            ->maxValue(99.99);
    }

    public static function porcentaje(float $porcentaje): string
    {
        return SkusTable::numero($porcentaje).' %';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('nombre')->label('Nombre')->searchable()->sortable(),
                TextColumn::make('tipo_cliente')->label('Tipo de cliente')->placeholder('Asignada cliente por cliente'),
                TextColumn::make('porcentaje')
                    ->label('Rentabilidad general')
                    ->badge(fn (ListaRentabilidad $record): bool => $record->porcentaje === null)
                    ->color(fn (ListaRentabilidad $record): ?string => $record->porcentaje === null ? 'warning' : null)
                    ->state(fn (ListaRentabilidad $record): string => $record->porcentaje === null ? 'Falta el porcentaje' : self::porcentaje((float) $record->porcentaje))
                    ->alignEnd(),
                TextColumn::make('excepciones_count')->label('SKU con otro porcentaje')->counts('excepciones')->alignEnd(),
                TextColumn::make('clientes')
                    ->label('Clientes')
                    ->state(fn (ListaRentabilidad $record): int => $record->estado === EstadoLista::Activa ? $record->clientes()->count() : 0)
                    ->alignEnd(),
                TextColumn::make('estado')->label('Estado')->badge(),
            ])
            ->defaultSort('nombre')
            ->filters([
                SelectFilter::make('estado')->label('Estado')->options(EstadoLista::class),
            ])
            ->recordActions([
                ViewAction::make()->label('Ver precios')->hidden(fn (ListaRentabilidad $record): bool => auth()->user()->can('update', $record)),
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListListasRentabilidad::route('/'),
            'create' => CreateListaRentabilidad::route('/create'),
            'view' => ViewListaRentabilidad::route('/{record}'),
            'edit' => EditListaRentabilidad::route('/{record}/edit'),
        ];
    }
}
