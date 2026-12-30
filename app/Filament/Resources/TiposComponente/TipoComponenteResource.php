<?php

namespace App\Filament\Resources\TiposComponente;

use App\Filament\Resources\Armados\ArmadoResource;
use App\Filament\Resources\Componentes\ComponenteResource;
use App\Filament\Resources\TiposComponente\Pages\ManageTiposComponente;
use App\Models\TipoComponente;
use App\Support\Catalogo;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Clases de piezas: caneca, tapa, accesorio... Crear una agrega su pestaña en Piezas y su campo en los envases. */
class TipoComponenteResource extends Resource
{
    protected static ?string $model = TipoComponente::class;

    protected static ?string $slug = 'tipos-de-pieza';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    protected static ?string $navigationLabel = 'Tipos de pieza';

    protected static ?string $modelLabel = 'tipo de pieza';

    protected static ?string $pluralModelLabel = 'tipos de pieza';

    protected static ?string $recordTitleAttribute = 'nombre';

    protected static string|\UnitEnum|null $navigationGroup = 'Comercial';

    protected static ?string $navigationParentItem = ArmadoResource::MENU;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('nombre')
                ->label('Nombre')
                ->required()
                ->maxLength(60)
                ->placeholder('Válvula')
                ->rule(fn (?TipoComponente $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                    $igual = TipoComponente::ordenados()->first(fn (TipoComponente $otro): bool => ! $otro->is($record) && Catalogo::slug($otro->nombre) === Catalogo::slug((string) $value));

                    if ($igual !== null) {
                        $fail("Ya existe \"{$igual->nombre}\".");
                    }
                }),
            TextInput::make('plural')
                ->label('En plural')
                ->required()
                ->maxLength(60)
                ->placeholder('Válvulas')
                ->helperText('Es el nombre de su pestaña.'),
            Toggle::make('varios')
                ->label('Un envase puede llevar varias')
                ->rule(fn (?TipoComponente $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                    if (! $value && $record?->tieneArmadosConVarios()) {
                        $fail('Hay envases que llevan más de una. Déjelos con una sola antes de apagarlo.');
                    }
                })
                ->helperText('Encendido, como en los accesorios: se eligen las que hagan falta. Apagado, como en la tapa: solo una.')
                ->columnSpanFull(),
            Toggle::make('obligatorio')
                ->label('Obligatorio en todo envase')
                ->helperText('Encendido, no se puede guardar un envase sin elegir una.')
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('nombre')->label('Nombre')->weight('bold'),
                TextColumn::make('cuantos')
                    ->label('En cada envase')
                    ->state(fn (TipoComponente $record): string => ($record->varios ? 'Una o varias' : 'Solo una').($record->obligatorio ? ', obligatoria' : ', opcional')),
                TextColumn::make('componentes_count')
                    ->label('Piezas')
                    ->counts('componentes')
                    ->url(fn (TipoComponente $record): string => ComponenteResource::getUrl('index', ['tab' => $record->slug]))
                    ->color('primary')
                    ->alignEnd(),
            ])
            ->defaultSort('orden')
            ->paginated(false)
            ->reorderable('orden')
            ->reorderRecordsTriggerAction(fn (Action $action, bool $isReordering): Action => $action
                ->button()
                ->label($isReordering ? 'Terminar de ordenar' : 'Ordenar arrastrando'))
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->modalDescription('Se puede borrar porque no tiene piezas.'),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageTiposComponente::route('/')];
    }
}
