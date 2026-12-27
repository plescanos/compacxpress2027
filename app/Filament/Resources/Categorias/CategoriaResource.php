<?php

namespace App\Filament\Resources\Categorias;

use App\Filament\Forms\Ubicacion;
use App\Filament\Resources\Categorias\Pages\ManageCategorias;
use App\Models\Categoria;
use App\Models\User;
use App\Support\Catalogo;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ColorColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class CategoriaResource extends Resource
{
    protected static ?string $model = Categoria::class;

    protected static ?string $slug = 'categorias';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static ?string $modelLabel = 'categoría';

    protected static ?string $pluralModelLabel = 'categorías';

    protected static string|\UnitEnum|null $navigationGroup = 'Comercial';

    protected static ?string $navigationParentItem = 'SKU';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('nombre')
                ->label('Nombre')
                ->required()
                ->maxLength(100)
                ->rule(fn (?Categoria $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                    $slug = Catalogo::normalizar(Categoria::COLUMNA, $value);
                    $registrada = Categoria::query()->where('slug', $slug)->first();

                    if ($registrada !== null && ! $registrada->is($record)) {
                        $fail("Ya existe \"{$registrada->nombre}\".");
                    }
                })
                ->helperText(fn (?Categoria $record): ?string => $record === null ? null : 'Si lo cambia, se cambia también en los SKU que la usan.'),
            ...Ubicacion::campos(Categoria::class),
            ColorPicker::make('color')
                ->label('Color')
                ->regex('/^#?[0-9a-fA-F]{6}$/')
                ->formatStateUsing(fn (?string $state): ?string => $state === null ? null : "#{$state}")
                ->dehydrateStateUsing(fn (?string $state): ?string => blank($state) ? null : strtolower(ltrim($state, '#'))),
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
                ColorColumn::make('color')
                    ->label('Color')
                    ->state(fn (Categoria $record): ?string => $record->color === null ? null : "#{$record->color}"),
                TextColumn::make('usos')
                    ->label('SKU que la usan')
                    ->state(fn (Categoria $record): int => $record->skus()->count()),
            ])
            ->defaultSort(fn (Builder $query): Builder => $query->orderBy('orden')->orderBy('nombre'))
            ->reorderable('orden')
            ->beforeReordering(fn () => Categoria::separarOrden())
            ->reorderRecordsTriggerAction(fn (Action $action, bool $isReordering): Action => $action
                ->button()
                ->label($isReordering ? 'Terminar de ordenar' : 'Ordenar arrastrando'))
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageCategorias::route('/')];
    }
}
