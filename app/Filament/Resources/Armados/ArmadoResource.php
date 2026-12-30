<?php

namespace App\Filament\Resources\Armados;

use App\Enums\ClientType;
use App\Filament\Resources\Armados\Pages\HistorialArmados;
use App\Filament\Resources\Armados\Pages\ManageArmados;
use App\Filament\Resources\Skus\SkuResource;
use App\Filament\Resources\Skus\Tables\SkusTable;
use App\Models\Armado;
use App\Models\User;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Panel de armados de canecas: qué lleva cada terminación del código y para quién es. */
class ArmadoResource extends Resource
{
    protected static ?string $model = Armado::class;

    protected static ?string $slug = 'armados';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPuzzlePiece;

    protected static ?string $navigationLabel = 'Armados de canecas';

    protected static ?string $modelLabel = 'armado';

    protected static ?string $pluralModelLabel = 'armados de canecas';

    protected static ?string $recordTitleAttribute = 'terminacion';

    protected static string|\UnitEnum|null $navigationGroup = 'Comercial';

    protected static ?string $navigationParentItem = 'SKU';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('terminacion')
                ->label('Terminación del código')
                ->required()
                ->length(3)
                ->regex('/^\d{3}$/')
                ->validationMessages(['regex' => 'Son tres números, como 011.'])
                ->unique(ignoreRecord: true)
                ->placeholder('011')
                ->disabledOn('edit')
                ->helperText(fn (string $operation): string => $operation === 'edit'
                    ? 'No cambia, porque los SKU la usan.'
                    : 'Los tres últimos números del código: 007 en G-DA05-007. Se asignará a las canecas que ya la tengan.'),
            TextInput::make('envase')
                ->label('Envase')
                ->required()
                ->maxLength(100)
                ->datalist(fn (): array => Armado::query()->distinct()->orderBy('envase')->pluck('envase')->all()),
            TextInput::make('capacidad_kg')
                ->label('Capacidad del envase')
                ->numeric()
                ->minValue(0.001)
                ->maxValue(9999999.999)
                ->suffix('kg')
                ->formatStateUsing(fn (mixed $state): mixed => is_numeric($state) ? (float) $state : $state)
                ->helperText('Cuánto cabe. Lo que trae cada SKU lo dice su presentación, y de ahí sale el flete.'),
            TextInput::make('etiqueta')
                ->label('Etiqueta')
                ->maxLength(100)
                ->datalist(fn (): array => Armado::query()->whereNotNull('etiqueta')->distinct()->orderBy('etiqueta')->pluck('etiqueta')->all()),
            self::siNo('respirador', 'Respirador'),
            self::siNo('tapa_con_accesorio', 'Tapa con accesorio'),
            self::campoTipos()
                ->label('Para quién es')
                // Quien no es de IT no debe ver un valor de relleno ni tomarlo por una decisión.
                ->visible(fn (?Armado $record): bool => ! $record?->por_confirmar || User::veAvisosDeIt())
                ->live()
                ->afterStateUpdated(fn (Set $set): mixed => $set('por_confirmar', false))
                ->helperText('Vacío es para todos. El sistema avisa si un cliente de otro tipo tiene este producto, pero no se lo quita. Un SKU puede tener su propia excepción.')
                ->columnSpanFull(),
            Toggle::make('por_confirmar')
                ->label('"Para quién es" es provisional')
                ->visible(fn (): bool => User::veAvisosDeIt())
                ->helperText('Solo lo ve IT. Mientras esté encendido, los demás leen "Por definir" y no reciben avisos. Se apaga solo al cambiar para quién es.')
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        $siNo = fn (?bool $valor): string => $valor === null ? 'No se indica' : ($valor ? 'Sí' : 'No');

        return $table
            ->columns([
                TextColumn::make('terminacion')->label('Terminación')->weight('bold')->searchable()->sortable(),
                TextColumn::make('envase')->label('Envase')->searchable()->sortable(),
                TextColumn::make('capacidad_kg')
                    ->label('Capacidad')
                    ->formatStateUsing(fn (string $state): string => SkusTable::numero((float) $state).' kg')
                    ->placeholder('—')
                    ->sortable()
                    ->alignEnd(),
                TextColumn::make('con_respirador')->label('Respirador')->state(fn (Armado $record): string => $siNo($record->respirador)),
                TextColumn::make('con_accesorio')->label('Tapa con accesorio')->state(fn (Armado $record): string => $siNo($record->tapa_con_accesorio)),
                TextColumn::make('etiqueta')->label('Etiqueta')->placeholder('—')->sortable(),
                TextColumn::make('para_quien')
                    ->label('Para quién')
                    ->state(fn (Armado $record): string => $record->paraQuien())
                    ->description(fn (Armado $record): ?string => $record->por_confirmar && User::veAvisosDeIt() ? 'Provisional' : null)
                    ->color(fn (Armado $record): ?string => $record->por_confirmar && User::veAvisosDeIt() ? 'warning' : null)
                    ->wrap(),
                TextColumn::make('skus_count')
                    ->label('SKU')
                    ->counts('skus')
                    ->url(fn (Armado $record): string => SkuResource::getUrl('index', ['filters' => ['armado' => ['value' => $record->terminacion]]]))
                    ->color('primary')
                    ->alignEnd(),
            ])
            ->defaultSort('terminacion')
            ->paginated(false)
            ->filters([
                Filter::make('por_confirmar')
                    ->label('Provisionales')
                    ->visible(fn (): bool => User::veAvisosDeIt())
                    ->query(fn (Builder $query): Builder => $query->where('por_confirmar', true)),
            ])
            ->recordActions([
                EditAction::make()
                    ->mutateRecordDataUsing(fn (array $data, Armado $record): array => $record->por_confirmar && ! User::veAvisosDeIt()
                        ? array_diff_key($data, array_flip(['tipos_cliente', 'por_confirmar']))
                        : $data),
                DeleteAction::make()
                    ->modalDescription('Se puede borrar porque ningún SKU lo usa.'),
            ]);
    }

    /** Uno o varios tipos de cliente. También lo usa la excepción de un SKU. */
    public static function campoTipos(): Select
    {
        return Select::make('tipos_cliente')
            ->multiple()
            ->options(ClientType::class);
    }

    private static function siNo(string $campo, string $etiqueta): Select
    {
        return Select::make($campo)
            ->label($etiqueta)
            ->boolean('Sí', 'No', 'No se indica')
            ->native(false);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageArmados::route('/'),
            'historial' => HistorialArmados::route('/historial'),
        ];
    }
}
