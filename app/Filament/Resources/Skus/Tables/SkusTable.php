<?php

namespace App\Filament\Resources\Skus\Tables;

use App\Enums\ClientType;
use App\Enums\EstadoSku;
use App\Filament\Resources\Skus\SkuResource;
use App\Models\Armado;
use App\Models\Etiqueta;
use App\Models\Presentacion;
use App\Models\Sku;
use App\Models\User;
use App\Support\Catalogo;
use App\Support\Mayusculas;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Js;
use Illuminate\Support\Str;

class SkusTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->description(new HtmlString(<<<'HTML'
                <style>.ayuda-toque { display: none } @media (hover: none) { .ayuda-mouse { display: none } .ayuda-toque { display: inline } }</style>
                <span class="ayuda-mouse">Pase el mouse sobre una foto para ampliarla y haga clic para verla en grande.</span>
                <span class="ayuda-toque">Toque una foto para verla en grande.</span>
                HTML))
            ->columns([
                self::columnaFoto(),
                TextColumn::make('codigo')
                    ->label('Código')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('nombre')
                    ->label('Nombre')
                    ->description(fn (Sku $record): ?string => $record->datosPresentacion?->nombre)
                    ->searchable(query: Mayusculas::buscar('nombre'))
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
                TextColumn::make('armado')
                    ->label('Armado')
                    ->description(fn (Sku $record): ?string => $record->datosArmado?->descripcion())
                    ->placeholder('—')
                    ->sortable()
                    ->wrap()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('para_quien')
                    ->label('Para quién')
                    ->state(fn (Sku $record): ?string => $record->tipos_cliente === null ? $record->datosArmado?->paraQuien() : ucfirst(Sku::nombresDeTipos($record->tipos_cliente)))
                    ->description(fn (Sku $record): ?string => match (true) {
                        $record->tipos_cliente !== null => 'Solo este SKU',
                        $record->tiposPorConfirmar() && User::veAvisosDeIt() => 'Provisional',
                        default => null,
                    })
                    ->placeholder('—')
                    ->wrap()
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
                    ->description(fn (Sku $record): ?string => self::factorFlete($record))
                    ->tooltip(fn (Sku $record): ?string => $record->peso() === null && $record->pagaFlete() ? 'Sin el volumen no se puede calcular el transporte.' : null)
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
                SelectFilter::make('armado')
                    ->label('Armado de la caneca')
                    ->options(fn (): array => Armado::opciones()),
                SelectFilter::make('para')
                    ->label('Para quién')
                    ->options(ClientType::class)
                    ->query(fn (Builder $query, array $data): Builder => ($tipo = ClientType::tryFrom((string) ($data['value'] ?? ''))) === null ? $query : $query->paraTipo($tipo)),
                Filter::make('excepciones_armado')
                    ->label('Con "para quién" propio')
                    ->query(fn (Builder $query): Builder => $query->whereNotNull('tipos_cliente')),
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
                Filter::make('factor_flete')
                    ->label('Sin flete o con factor distinto de 1')
                    ->query(fn (Builder $query): Builder => $query->where('factor_flete', '!=', 1)),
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

    /**
     * Avisa cuando un SKU no es para el tipo de los clientes que lo tienen. Solo sale si hay alguno.
     *
     * @param  Closure(): Collection<int, ClientType>  $tipos
     * @param  Closure(): int  $cuantos
     * @param  Closure(): Collection<int, int>  $permitidos  ids de los que ya se aceptaron como excepción
     */
    public static function columnaNoCorresponde(Closure $tipos, Closure $cuantos, Closure $permitidos): TextColumn
    {
        return TextColumn::make('no_corresponde')
            ->label('Por revisar')
            ->state(fn (Sku $record): ?string => $permitidos()->contains($record->id) ? null : $record->avisoPara($tipos()))
            ->badge()
            ->color('warning')
            ->wrap()
            ->visible(fn (): bool => $cuantos() > 0);
    }

    /**
     * @param  Closure(): Collection<int, ClientType>  $tipos
     * @param  Closure(): int  $cuantos
     * @param  Closure(): Collection<int, int>  $permitidos  ids de los que ya se aceptaron como excepción
     */
    public static function filtroNoCorresponde(Closure $tipos, Closure $cuantos, Closure $permitidos): Filter
    {
        return Filter::make('no_corresponde')
            ->label(fn (): string => "No son para su tipo de cliente ({$cuantos()})")
            ->visible(fn (): bool => $cuantos() > 0)
            ->query(fn (Builder $query): Builder => $query->conAvisoPara($tipos())->whereNotIn('skus.id', $permitidos()));
    }

    /** Miniatura que se amplía al pasar el mouse y se abre en grande al tocarla. */
    public static function columnaFoto(): ImageColumn
    {
        return ImageColumn::make('foto')
            ->label('Foto')
            ->disk(Sku::DISCO_FOTOS)
            ->checkFileExistence(false)
            ->state(fn (Sku $record): ?string => $record->fotoFaltante() === null ? $record->foto : null)
            ->placeholder(fn (Sku $record): ?string => User::veAvisosDeIt() ? $record->fotoFaltante() : null)
            ->extraAttributes(['style' => 'width: max-content; max-width: 10rem; white-space: normal; overflow-wrap: anywhere'])
            ->square()
            ->imageSize(56)
            ->alt(fn (Sku $record): string => "Ampliar la foto de {$record->nombre}")
            ->extraImgAttributes(fn (Sku $record): array => ['style' => 'cursor: zoom-in', 'x-tooltip' => self::vistaPrevia($record)])
            ->action(self::verFoto())
            // Sin foto no hay qué ampliar: la celda abre el SKU, como el resto de la fila.
            ->url(fn (Sku $record): ?string => $record->urlFoto() === null && auth()->user()->can('update', $record) ? SkuResource::getUrl('edit', ['record' => $record]) : null)
            ->disabledClick(fn (Sku $record): bool => $record->urlFoto() === null && auth()->user()->cannot('update', $record));
    }

    /** La foto en grande: con clic, con el dedo o con el teclado. */
    private static function verFoto(): Action
    {
        return Action::make('verFoto')
            ->modalHeading(fn (Sku $record): string => $record->nombre)
            ->modalDescription(fn (Sku $record): string => implode(' · ', array_filter([$record->codigo, $record->datosPresentacion?->nombre])))
            ->modalContent(fn (Sku $record): View => view('filament.skus.foto', ['sku' => $record]))
            ->modalWidth(Width::TwoExtraLarge)
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Cerrar');
    }

    /** Foto mediana al pasar el mouse, a la izquierda para no tapar los datos de la fila. En pantallas táctiles no sale: ahí se toca para verla en grande. */
    private static function vistaPrevia(Sku $sku): string
    {
        $imagen = Js::from('<img src="'.e($sku->urlFoto()).'" alt="" style="width: 16rem; height: 16rem; object-fit: contain">');

        return "{ content: {$imagen}, allowHTML: true, theme: \$store.theme, placement: 'left', delay: [150, 0], touch: false }";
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

    /** Solo si no es el normal: así se ve por qué ese SKU suma más o menos flete. */
    public static function factorFlete(Sku $sku): ?string
    {
        return match (true) {
            ! $sku->pagaFlete() => 'No paga flete',
            (float) $sku->factor_flete === 1.0 => null,
            default => 'Factor '.self::numero((float) $sku->factor_flete),
        };
    }

    /** Sin ceros de más: 1.500 → 1.5. */
    public static function numero(float $valor): string
    {
        return rtrim(rtrim(number_format($valor, 3), '0'), '.');
    }
}
