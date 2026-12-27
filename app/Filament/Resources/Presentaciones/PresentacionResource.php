<?php

namespace App\Filament\Resources\Presentaciones;

use App\Filament\Forms\Ubicacion;
use App\Filament\Resources\Presentaciones\Pages\ManagePresentaciones;
use App\Filament\Resources\Skus\Tables\SkusTable;
use App\Models\Presentacion;
use App\Models\User;
use App\Support\Catalogo;
use App\Support\PesoSku;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class PresentacionResource extends Resource
{
    protected static ?string $model = Presentacion::class;

    protected static ?string $slug = 'presentaciones';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBeaker;

    protected static ?string $modelLabel = 'presentación';

    protected static ?string $pluralModelLabel = 'presentaciones';

    protected static string|\UnitEnum|null $navigationGroup = 'Comercial';

    protected static ?string $navigationParentItem = 'SKU';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('nombre')
                ->label('Nombre')
                ->required()
                ->maxLength(100)
                ->placeholder('20Kg. Dispensador')
                ->live(onBlur: true)
                ->afterStateUpdated(function (?string $state, ?string $old, Get $get, Set $set): void {
                    Ubicacion::olvidar($set);

                    // Un volumen escrito a mano manda: solo se llena si está vacío o si salió del nombre anterior.
                    if (blank($get('contenido')) || (float) $get('contenido') === PesoSku::volumen(PesoSku::desdeTexto($old))) {
                        $set('contenido', PesoSku::volumen(PesoSku::desdeTexto($state)));
                    }
                })
                ->rule(fn (?Presentacion $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                    $slug = Catalogo::normalizar(Presentacion::COLUMNA, $value);
                    $registrada = Presentacion::query()->where('slug', $slug)->first();

                    if ($registrada !== null && ! $registrada->is($record)) {
                        $fail("Ya existe \"{$registrada->nombre}\".");
                    }
                })
                ->helperText(fn (?Presentacion $record): ?string => $record === null ? null : 'Si lo cambia, se cambia también en los SKU que la usan.'),
            ...Ubicacion::campos(Presentacion::class),
            TextInput::make('contenido')
                ->label('Volumen para el flete')
                ->numeric()
                ->step(0.001)
                ->minValue(PesoSku::MINIMO)
                ->maxValue(9999999.999)
                ->helperText('El flete por kilo se multiplica por este número. Se llena solo con lo que dice el nombre: "20Kg. Dispensador" es 20. De un galón para abajo siempre es 1. Puede corregirlo. Al cambiarlo, también cambia en los SKU que tenían el anterior; los que tienen otro propio lo conservan.'),
            Toggle::make('volumen_por_revisar')
                ->label('Volumen por revisar')
                ->visible(fn (): bool => User::veAvisosDeIt())
                ->helperText('Encendido: sus SKU se listan aparte al cargar un archivo. Solo lo ve IT. Apáguelo cuando el volumen esté confirmado.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('orden')
                    ->label('Orden')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->visible(fn (): bool => User::veAvisosDeIt()),
                TextColumn::make('nombre')->label('Nombre')->searchable()->sortable(),
                TextColumn::make('contenido')
                    ->label('Volumen para el flete')
                    ->state(fn (Presentacion $record): ?string => $record->contenido === null ? null : SkusTable::numero((float) $record->contenido))
                    ->placeholder('Sin volumen fijo'),
                TextColumn::make('volumen_por_revisar')
                    ->label('Observación')
                    ->visible(fn (): bool => User::veAvisosDeIt())
                    ->badge()
                    ->color('warning')
                    ->state(fn (Presentacion $record): ?string => $record->volumen_por_revisar ? 'Volumen por revisar' : null),
                TextColumn::make('usos')
                    ->label('SKU que la usan')
                    ->state(fn (Presentacion $record): int => $record->skus()->count()),
            ])
            ->defaultSort(fn (Builder $query): Builder => $query->orderBy('orden')->orderBy('nombre'))
            ->reorderable('orden')
            ->beforeReordering(fn () => Presentacion::separarOrden())
            ->reorderRecordsTriggerAction(fn (Action $action, bool $isReordering): Action => $action
                ->button()
                ->label($isReordering ? 'Terminar de ordenar' : 'Ordenar arrastrando'))
            ->filters([
                Filter::make('volumen_por_revisar')
                    ->label('Volumen por revisar')
                    ->visible(fn (): bool => User::veAvisosDeIt())
                    ->query(fn (Builder $query): Builder => $query->where('volumen_por_revisar', true)),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManagePresentaciones::route('/')];
    }
}
