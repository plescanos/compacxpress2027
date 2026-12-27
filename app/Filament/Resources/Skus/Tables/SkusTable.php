<?php

namespace App\Filament\Resources\Skus\Tables;

use App\Enums\EstadoSku;
use App\Models\Etiqueta;
use App\Models\Presentacion;
use App\Models\Sku;
use App\Models\User;
use App\Support\Catalogo;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Support\Colors\Color;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class SkusTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                ImageColumn::make('foto')
                    ->label('Foto')
                    ->disk(Sku::DISCO_FOTOS)
                    ->checkFileExistence(false)
                    ->state(fn (Sku $record): ?string => User::veAvisosDeIt() && $record->fotoFaltante() !== null ? null : $record->foto)
                    ->placeholder(fn (Sku $record): ?string => User::veAvisosDeIt() ? $record->fotoFaltante() : null)
                    ->extraAttributes(['style' => 'width: max-content; max-width: 10rem; white-space: normal; overflow-wrap: anywhere'])
                    ->square()
                    ->imageSize(40),
                TextColumn::make('codigo')
                    ->label('Código')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('nombre')
                    ->label('Nombre')
                    ->description(fn (Sku $record): ?string => $record->datosPresentacion?->nombre)
                    ->searchable(['nombre'])
                    ->sortable()
                    ->wrap(),
                TextColumn::make('datosCategoria.nombre')
                    ->label('Categoría')
                    ->badge()
                    ->color(fn (Sku $record): string|array => $record->datosCategoria?->color === null ? 'gray' : Color::hex("#{$record->datosCategoria->color}"))
                    ->placeholder('—')
                    ->searchable()
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->ordenados($direction)),
                TextColumn::make('etiquetas.nombre')
                    ->label('Etiquetas')
                    ->badge()
                    ->color('info')
                    ->placeholder('—')
                    ->searchable()
                    ->wrap()
                    ->toggleable(),
                TextColumn::make('caracteristicas')
                    ->label('Características')
                    ->state(fn (Sku $record): array => Sku::textosDeCaracteristicas($record->caracteristicas)->all())
                    ->listWithLineBreaks()
                    ->placeholder('—')
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->conCaracteristica(
                        fn (string $texto): bool => str_contains(Str::lower(Str::ascii($texto)), Str::lower(Str::ascii($search))),
                    ))
                    ->toggleable(),
                TextColumn::make('marca')
                    ->label('Marca')
                    ->placeholder('—')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('precio')
                    ->label('PVP con IVA')
                    ->state(fn (Sku $record): ?string => self::total($record->precioConIva()))
                    ->description(fn (Sku $record): ?string => ($total = self::total($record->precioSinIva())) === null ? null : "{$total} sin IVA")
                    ->placeholder('Sin precio')
                    ->alignEnd(),
                TextColumn::make('peso')
                    ->label('Volumen flete')
                    ->badge(fn (Sku $record): bool => $record->peso() === null)
                    ->state(fn (Sku $record): string => ($peso = $record->peso()) === null ? 'Sin volumen' : self::numero($peso))
                    ->color(fn (Sku $record): ?string => $record->peso() === null ? 'warning' : null)
                    ->tooltip(fn (Sku $record): ?string => $record->peso() === null ? 'Sin el volumen no se puede calcular el transporte.' : null)
                    ->alignEnd(),
                TextColumn::make('estado')
                    ->label('Estado')
                    ->badge(),
            ])
            ->defaultSort(fn (Builder $query): Builder => $query->ordenados())
            ->filters([
                SelectFilter::make('estado')
                    ->label('Estado')
                    ->options(EstadoSku::class),
                SelectFilter::make('categoria')
                    ->label('Categoría')
                    ->options(fn (): array => Catalogo::opciones('categoria')),
                SelectFilter::make('presentacion')
                    ->label('Presentación')
                    ->options(fn (): array => Catalogo::opciones('presentacion')),
                SelectFilter::make('marca')
                    ->label('Marca')
                    ->options(fn (): array => Catalogo::opciones('marca')),
                SelectFilter::make('etiquetas')
                    ->label('Etiquetas')
                    ->multiple()
                    ->options(fn (): array => Etiqueta::enUso())
                    ->query(fn (Builder $query, array $data): Builder => blank($data['values'] ?? null)
                        ? $query
                        : $query->whereHas('etiquetas', fn (Builder $etiquetas): Builder => $etiquetas->whereIn('slug', $data['values']))),
                SelectFilter::make('caracteristicas')
                    ->label('Características')
                    ->multiple()
                    ->options(fn (): array => self::caracteristicasEnUso())
                    ->query(fn (Builder $query, array $data): Builder => blank($data['values'] ?? null)
                        ? $query
                        : $query->conCaracteristica(fn (string $texto): bool => in_array($texto, $data['values'], true))),
                Filter::make('sin_precio')
                    ->label('Solo los que no tienen precio')
                    ->query(fn (Builder $query): Builder => $query->whereNull('pvp')),
                Filter::make('volumen_por_revisar')
                    ->label('Volumen por revisar')
                    ->visible(fn (): bool => User::veAvisosDeIt())
                    ->query(fn (Builder $query): Builder => $query->whereIn('presentacion', Presentacion::query()->select('slug')->where('volumen_por_revisar', true))),
                Filter::make('sin_peso')
                    ->label('Solo los que no tienen volumen')
                    ->query(fn (Builder $query): Builder => $query->whereNull('peso_kg')),
            ])
            ->recordActions([
                ViewAction::make()
                    ->hidden(fn (Sku $record): bool => auth()->user()->can('update', $record)),
                EditAction::make(),
            ])
            ->emptyStateIcon(Heroicon::OutlinedCube)
            ->emptyStateHeading('Todavía no hay SKU')
            ->emptyStateDescription('Cree el primero con "Crear SKU" o traiga todos juntos con "Cargar SKU".');
    }

    /** @return array<string, string> */
    private static function caracteristicasEnUso(): array
    {
        return Sku::query()->whereNotNull('caracteristicas')->distinct()->pluck('caracteristicas')
            ->flatMap(fn (array $pares): array => Sku::textosDeCaracteristicas($pares)->all())
            ->unique()->sort()->mapWithKeys(fn (string $texto): array => [$texto => $texto])->all();
    }

    /** $12.50, o con el tercer decimal solo si lo tiene. */
    public static function dinero(?float $valor): ?string
    {
        if ($valor === null) {
            return null;
        }

        return '$'.number_format($valor, round($valor, 2) === round($valor, 3) ? 2 : 3);
    }

    /** Con IVA se muestra en centavos, como en una factura. */
    public static function total(?float $valor): ?string
    {
        return $valor === null ? null : '$'.number_format($valor, 2);
    }

    /** Sin ceros de más: 1.500 → 1.5. */
    public static function numero(float $valor): string
    {
        return rtrim(rtrim(number_format($valor, 3), '0'), '.');
    }
}
