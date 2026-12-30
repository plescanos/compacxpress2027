<?php

namespace App\Filament\Resources\Componentes;

use App\Filament\Resources\Armados\ArmadoResource;
use App\Filament\Resources\Componentes\Pages\ManageComponentes;
use App\Filament\Resources\Skus\Tables\SkusTable;
use App\Models\Componente;
use App\Models\TipoComponente;
use BackedEnum;
use Closure;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Gestión de envases: el catálogo de partes (envases, tapas, accesorios, etiquetas...) con las que se definen los armados. */
class ComponenteResource extends Resource
{
    public const MENU = 'Gestión de envases';

    private const SIN_ARMADOS = 'Ninguno: elegirlo en un armado';

    protected static ?string $model = Componente::class;

    protected static ?string $slug = 'envases';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArchiveBox;

    protected static ?string $navigationLabel = self::MENU;

    protected static ?string $modelLabel = 'componente';

    protected static ?string $pluralModelLabel = 'componentes';

    protected static ?string $recordTitleAttribute = 'nombre';

    protected static string|\UnitEnum|null $navigationGroup = 'Comercial';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Select::make('tipo')
                ->label('Qué es')
                ->options(fn (): array => TipoComponente::ordenados()->pluck('nombre', 'slug')->all())
                ->default(fn (ManageComponentes $livewire): ?string => $livewire->tipoElegido())
                ->required()
                ->live()
                ->native(false)
                ->disabledOn('edit')
                ->helperText(fn (string $operation): string => $operation === 'edit' ? 'No cambia, porque los armados lo usan así.' : 'Si no está en la lista, créelo en "Tipos de componente".')
                ->columnSpanFull(),
            ...self::campos(),
            Toggle::make('activo')
                ->label('Activo')
                ->default(true)
                ->helperText('Apáguelo si ya no se usa: deja de ofrecerse en los armados, pero los que lo llevan lo conservan.')
                ->columnSpanFull(),
        ]);
    }

    /**
     * Los datos de un componente. También se usan para agregar uno desde el formulario de un armado.
     *
     * @param  ?string  $tipo  slug, cuando no se elige en el formulario
     * @return list<Component>
     */
    public static function campos(?string $tipo = null): array
    {
        $tipoDe = fn (Get $get): ?string => $tipo ?? $get('tipo');
        // Dentro del formulario de un armado, el registro es el armado.
        $editado = fn (?Model $record): ?Componente => $record instanceof Componente ? $record : null;

        return [
            TextInput::make('nombre')
                ->label('Nombre')
                ->required()
                ->maxLength(100)
                ->placeholder(fn (Get $get): string => $tipoDe($get) === TipoComponente::ENVASE ? 'Bidón cuadrado de 20 kg' : 'Nombre completo')
                ->rule(fn (Get $get, ?Model $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get, $record, $tipoDe, $editado): void {
                    $igual = Componente::igualA((string) $tipoDe($get), (string) $value, $editado($record));

                    if ($igual !== null) {
                        $fail("Ya existe \"{$igual->nombre}\"".($igual->activo ? '.' : ', pero está inactivo. Actívelo en lugar de crear otro.'));
                    }
                })
                ->helperText(fn (?Model $record): string => blank($usos = $editado($record)?->armados->pluck('terminacion')->implode(', '))
                    ? 'Escríbalo completo, con forma, color y tamaño si importan: así se lee en los armados.'
                    : "Si lo cambia, cambia en los armados que lo llevan: {$usos}.")
                ->columnSpanFull(),
            TextInput::make('capacidad_kg')
                ->label('Capacidad')
                ->numeric()
                ->minValue(0.001)
                ->maxValue(9999999.999)
                ->suffix('kg')
                ->formatStateUsing(fn (mixed $state): mixed => is_numeric($state) ? (float) $state : $state)
                ->visible(fn (Get $get): bool => $tipoDe($get) === TipoComponente::ENVASE)
                ->helperText('Cuánto cabe. Lo que trae cada SKU lo dice su presentación, y de ahí sale el flete.'),
            TextInput::make('codigo')
                ->label('Código en el cartel')
                ->maxLength(20)
                // Se guarda en mayúsculas, así que se compara así.
                ->dehydrateStateUsing(fn (?string $state): ?string => blank($state) ? null : mb_strtoupper(trim($state)))
                ->mutateStateForValidationUsing(fn (?string $state): ?string => blank($state) ? null : mb_strtoupper(trim($state)))
                ->unique(Componente::class, 'codigo', ignorable: $editado)
                ->placeholder('C2, T5, E1...')
                ->helperText('Opcional. El del cartel de armado de la fábrica.'),
            TextInput::make('nota')
                ->label('Nota')
                ->maxLength(255)
                ->helperText('Opcional. Proveedor, material o cualquier aclaración.')
                ->columnSpanFull(),
        ];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->description('"Armados que lo llevan" se llena sola: son los tres últimos números del código del SKU (007 en G-DA05-007). Toque un número para abrir ese armado y cambiar sus partes. Para uno que no existe, como 011, use "Crear armado".')
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['datosTipo', 'armados']))
            ->columns([
                TextColumn::make('nombre')
                    ->label('Nombre')
                    ->description(fn (Componente $record): ?string => $record->nota)
                    ->weight('bold')
                    ->searchable()
                    ->wrap(),
                TextColumn::make('datosTipo.nombre')
                    ->label('Qué es')
                    ->badge()
                    ->color('gray')
                    ->visible(fn (ManageComponentes $livewire): bool => $livewire->tipoElegido() === null),
                TextColumn::make('codigo')->label('Código')->placeholder('—')->searchable(),
                TextColumn::make('capacidad_kg')
                    ->label('Capacidad')
                    ->formatStateUsing(fn (string $state): string => SkusTable::numero((float) $state).' kg')
                    ->placeholder('—')
                    ->visible(fn (ManageComponentes $livewire): bool => in_array($livewire->tipoElegido(), [null, TipoComponente::ENVASE], true)),
                TextColumn::make('usos')
                    ->label('Armados que lo llevan')
                    ->headerTooltip('Se llena sola. Son los tres últimos números del código del SKU: 007 en G-DA05-007.')
                    ->state(fn (Componente $record): array => $record->armados->pluck('terminacion')->all() ?: [self::SIN_ARMADOS])
                    // Con $state en la función, cada número lleva su propio enlace.
                    ->url(fn (Componente $record, string $state): string => $state === self::SIN_ARMADOS
                        ? ArmadoResource::getUrl()
                        : ArmadoResource::urlEditar($record->armados->firstWhere('terminacion', $state)))
                    ->color('primary')
                    ->wrap(),
                TextColumn::make('estado')
                    ->label('Estado')
                    ->state(fn (Componente $record): string => $record->activo ? 'Activo' : 'Inactivo')
                    ->badge()
                    ->color(fn (Componente $record): string => $record->activo ? 'success' : 'gray'),
            ])
            ->defaultSort(fn (Builder $query): Builder => $query->porTipo())
            ->paginated(false)
            ->filters([
                TernaryFilter::make('activo')->label('Estado')->trueLabel('Activos')->falseLabel('Inactivos')->placeholder('Todos'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->modalDescription('Se puede borrar porque ningún armado lo lleva.'),
            ])
            ->emptyStateHeading('Todavía no hay ninguno')
            ->emptyStateDescription('Agréguelo con "Agregar componente" y luego elíjalo en los armados que lo llevan.');
    }

    public static function getPages(): array
    {
        return ['index' => ManageComponentes::route('/')];
    }
}
