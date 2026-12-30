<?php

namespace App\Filament\Resources\Clientes\Pages;

use App\Enums\ClientType;
use App\Enums\EstadoLista;
use App\Enums\ExcepcionProducto;
use App\Filament\Forms\Aviso;
use App\Filament\Resources\Clientes\ClienteResource;
use App\Filament\Resources\ListasProductos\ListaProductoResource;
use App\Filament\Resources\Skus\Tables\SkusTable;
use App\Models\Cliente;
use App\Models\Sku;
use App\Support\Catalogo;
use App\Support\Mayusculas;
use App\Support\PrecioConsumidor;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as Lista;

/**
 * Los productos de un cliente con su precio al consumidor final. Quien ve clientes la consulta; quien los gestiona
 * hace aquí las excepciones: otro factor de flete, productos de más o de menos, o fuera de su tipo de cliente, sin cambiar la lista de los demás.
 */
class ProductosCliente extends Page implements HasTable
{
    use InteractsWithRecord;
    use InteractsWithTable;

    protected static string $resource = ClienteResource::class;

    protected static ?string $breadcrumb = 'Productos y precios';

    /** Contados una vez por petición. */
    private ?int $noCorresponden = null;

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
    }

    /** En cada petición, también al volver de una acción: el permiso pudo cambiar. */
    public function booted(): void
    {
        abort_unless(auth()->user()?->can('view', $this->getRecord()), 403);
    }

    public function getTitle(): string
    {
        return "Productos y precios de {$this->cliente()->nombre()}";
    }

    public function getSubheading(): string
    {
        $lista = $this->cliente()->listaProducto;

        return ($lista === null ? 'Sin lista asignada' : "Lista: {$lista->nombre}")
            .'. Son los precios para el consumidor final, con IVA y flete, al '.now()->format('d/m/Y').'. No son los precios a los que compra el cliente.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('back')
                ->label('Regresar')
                ->color('gray')
                ->url(ClienteResource::getUrl()),
            Action::make('editarCliente')
                ->label('Editar cliente')
                ->color('gray')
                ->visible(fn (): bool => $this->puedeCambiar())
                ->url(fn (): string => ClienteResource::getUrl('edit', ['record' => $this->cliente()])),
        ];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Aviso::make(fn (): string => $this->cliente()->listaProducto === null ? 'Este cliente no tiene una lista de productos' : 'Su lista de productos está inactiva')
                ->key('avisoLista')
                ->description('Solo tiene los productos que se le agreguen aquí. Elija una lista activa en "Editar cliente".')
                ->visible(fn (): bool => $this->cliente()->listaProducto?->estado !== EstadoLista::Activa),
            Aviso::make('Falta el flete por kilo de este cliente')
                ->key('avisoFlete')
                ->description('Sin él no se calculan los precios. Escríbalo en "Editar cliente". Si no se le cobra transporte, escriba 0.')
                ->visible(fn (): bool => $this->cliente()->flete_por_kilo === null),
            Aviso::make(fn (): string => ($total = $this->cuantosNoCorresponden()) === 1 ? 'Un producto no es para este tipo de cliente' : "{$total} productos no son para este tipo de cliente")
                ->key('avisoTipo')
                ->description('El cliente los sigue viendo. Revíselos con el filtro "No son para su tipo de cliente": si este cliente los compra por una razón particular, use "Permitir solo a este cliente"; si no, quítelos. Para cambiar la regla de todos, edite "Para quién es" en el SKU, o en su envase desde Gestión de envases.')
                ->visible(fn (): bool => $this->cuantosNoCorresponden() > 0),
            EmbeddedTable::make(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => $this->cliente()->productos()->with(['datosCategoria', 'datosPresentacion', 'datosArmado']))
            ->modelLabel('SKU')
            ->pluralModelLabel('SKU')
            ->description(fn (): ?string => $this->descripcion())
            ->columns([
                SkusTable::columnaFoto(),
                TextColumn::make('codigo')->label('Código')->searchable()->sortable()->visibleFrom('md'),
                TextColumn::make('nombre')
                    ->label('Producto')
                    ->description(fn (Sku $record): string => implode(' · ', array_filter([
                        $record->datosPresentacion?->nombre,
                        $this->cliente()->excepcion($record) === ExcepcionProducto::Agregado ? 'Agregado solo a este cliente' : null,
                        $this->cliente()->permitidos()->contains($record->id)
                            ? 'Permitido solo a este cliente'.(($motivo = $this->cliente()->motivoPermitido($record)) === null ? '' : ": {$motivo}")
                            : null,
                    ])))
                    ->searchable(query: Mayusculas::buscar('nombre'))
                    ->sortable()
                    ->wrap(),
                TextColumn::make('pvp_base')
                    ->label('PVP con IVA')
                    ->state(fn (Sku $record): ?string => SkusTable::total($record->precioConIva()))
                    ->placeholder('—')
                    ->alignEnd(),
                TextColumn::make('volumen')
                    ->label('Volumen')
                    ->state(fn (Sku $record): ?string => ($volumen = $record->peso()) === null ? null : SkusTable::numero($volumen))
                    ->placeholder('—')
                    ->alignEnd(),
                TextColumn::make('factor')
                    ->label('Factor')
                    ->state(fn (Sku $record): string => SkusTable::numero($this->cliente()->factorFlete($record)))
                    ->description(fn (Sku $record): ?string => $this->cliente()->factorPropio($record) === null ? null : 'Solo este cliente')
                    ->color(fn (Sku $record): ?string => $this->cliente()->factorPropio($record) === null ? null : 'info')
                    ->alignEnd(),
                TextColumn::make('flete')
                    ->label('Flete')
                    ->state(fn (Sku $record): ?string => SkusTable::dinero(PrecioConsumidor::flete($record, $this->cliente())))
                    ->placeholder('—')
                    ->alignEnd(),
                TextColumn::make('precio_final')
                    ->label('Precio final')
                    ->state(fn (Sku $record): string => PrecioConsumidor::loQueFalta($record, $this->cliente()) ?? SkusTable::total(PrecioConsumidor::total($record, $this->cliente())))
                    ->badge(fn (Sku $record): bool => PrecioConsumidor::loQueFalta($record, $this->cliente()) !== null)
                    ->color(fn (Sku $record): ?string => PrecioConsumidor::loQueFalta($record, $this->cliente()) === null ? null : 'warning')
                    ->weight('bold')
                    ->alignEnd(),
                SkusTable::columnaNoCorresponde(fn (): Lista => $this->tipos(), fn (): int => $this->cuantosNoCorresponden(), fn (): Lista => $this->cliente()->permitidos()),
            ])
            ->defaultSort(fn (Builder $query): Builder => $query->ordenados())
            ->filters([
                SelectFilter::make('categoria')->label('Categoría')->options(fn (): array => Catalogo::opciones('categoria')),
                Filter::make('excepciones')
                    ->label('Solo las excepciones de este cliente')
                    ->query(fn (Builder $query): Builder => $query->whereIn('skus.id', $this->cliente()->excepciones()->select('skus.id'))),
                SkusTable::filtroNoCorresponde(fn (): Lista => $this->tipos(), fn (): int => $this->cuantosNoCorresponden(), fn (): Lista => $this->cliente()->permitidos()),
            ])
            ->headerActions([
                Action::make('agregar')
                    ->label('Agregar productos')
                    ->icon(Heroicon::OutlinedPlusCircle)
                    ->authorize(fn (): bool => $this->puedeCambiar())
                    ->modalHeading('Agregar productos solo a este cliente')
                    ->modalDescription('Los demás clientes de su lista no cambian.')
                    ->modalSubmitActionLabel('Agregar')
                    ->schema([
                        Select::make('skus')
                            ->label('SKU')
                            ->multiple()
                            ->required()
                            ->searchable()
                            ->options(fn (): array => Sku::query()->activos()->whereNotIn('id', $this->cliente()->productos()->select('skus.id'))->orderBy('nombre')
                                ->get()->mapWithKeys(fn (Sku $sku): array => [$sku->id => "{$sku->codigo} · {$sku->nombre}"])->all())
                            ->helperText('Aparecen los que hoy no tiene, también los que se le quitaron.'),
                    ])
                    ->action(function (array $data): void {
                        $this->cliente()->agregarProductos(array_map(intval(...), $data['skus']));
                        $this->noCorresponden = null;
                        $this->avisar('Productos agregados a este cliente');
                    }),
            ])
            ->recordActions([
                Action::make('cambiarFactor')
                    ->label('Cambiar factor')
                    ->iconButton()
                    ->tooltip('Cambiar factor')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->authorize(fn (): bool => $this->puedeCambiar())
                    ->modalHeading(fn (Sku $record): string => "Factor de flete de {$record->nombre}")
                    ->modalWidth(Width::Medium)
                    ->modalSubmitActionLabel('Guardar')
                    ->fillForm(fn (Sku $record): array => ['factor_flete' => $this->cliente()->factorPropio($record)])
                    ->schema([ListaProductoResource::campoFactor('Vale solo para este cliente. Déjelo vacío para usar el de su lista.')])
                    ->action(fn (Sku $record, array $data) => $this->ponerFactor([$record->id], $data['factor_flete'])),
                Action::make('permitir')
                    ->label('Permitir solo a este cliente')
                    ->iconButton()
                    ->tooltip('Permitir solo a este cliente')
                    ->icon(Heroicon::OutlinedCheckBadge)
                    ->color('success')
                    ->authorize(fn (): bool => $this->puedeCambiar())
                    ->visible(fn (Sku $record): bool => $this->cliente()->avisoDe($record) !== null)
                    ->modalHeading(fn (Sku $record): string => "Permitir {$record->nombre} solo a este cliente")
                    ->modalDescription(fn (Sku $record): string => $this->cliente()->avisoDe($record).'. Este cliente lo comprará como excepción y ya no saldrá por revisar. La regla sigue igual para los demás.')
                    ->modalWidth(Width::Large)
                    ->modalSubmitActionLabel('Permitir')
                    ->schema([self::campoMotivo()])
                    ->action(fn (Sku $record, array $data) => $this->permitir([$record->id], $data['motivo'])),
                Action::make('dejarDePermitir')
                    ->label('Quitar el permiso especial')
                    ->iconButton()
                    ->tooltip('Quitar el permiso especial')
                    ->icon(Heroicon::OutlinedArrowUturnLeft)
                    ->color('gray')
                    ->authorize(fn (): bool => $this->puedeCambiar())
                    ->visible(fn (Sku $record): bool => $this->cliente()->permitidos()->contains($record->id))
                    ->requiresConfirmation()
                    ->modalHeading('¿Quitar el permiso especial?')
                    ->modalDescription('El cliente conserva el producto, pero volverá a salir por revisar si no es para su tipo.')
                    ->action(function (Sku $record): void {
                        $this->cliente()->dejarDePermitir([$record->id]);
                        $this->noCorresponden = null;
                        $this->avisar('Permiso especial quitado');
                    }),
                Action::make('quitar')
                    ->label('Quitar')
                    ->iconButton()
                    ->tooltip('Quitar a este cliente')
                    ->icon(Heroicon::XMark)
                    ->color('danger')
                    ->authorize(fn (): bool => $this->puedeCambiar())
                    ->requiresConfirmation()
                    ->modalHeading('¿Quitar este producto a este cliente?')
                    ->modalDescription('Los demás clientes de su lista lo siguen teniendo. Puede devolverlo con "Agregar productos".')
                    ->action(fn (Sku $record) => $this->quitar([$record->id])),
            ])
            ->toolbarActions([
                BulkAction::make('cambiarFactorVarios')
                    ->label('Cambiar factor de los marcados')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->authorize(fn (): bool => $this->puedeCambiar())
                    ->modalHeading('Factor de flete de los SKU marcados')
                    ->modalWidth(Width::Medium)
                    ->modalSubmitActionLabel('Guardar')
                    ->schema([ListaProductoResource::campoFactor('Vale solo para este cliente. Déjelo vacío para usar el de su lista.')])
                    ->deselectRecordsAfterCompletion()
                    ->action(fn (Collection $records, array $data) => $this->ponerFactor($records->modelKeys(), $data['factor_flete'])),
                BulkAction::make('permitirVarios')
                    ->label('Permitir solo a este cliente')
                    ->icon(Heroicon::OutlinedCheckBadge)
                    ->color('success')
                    ->authorize(fn (): bool => $this->puedeCambiar())
                    ->visible(fn (): bool => $this->cuantosNoCorresponden() > 0)
                    ->modalDescription('De los marcados, se permiten los que no son para su tipo de cliente. La regla sigue igual para los demás.')
                    ->modalWidth(Width::Large)
                    ->modalSubmitActionLabel('Permitir')
                    ->schema([self::campoMotivo()])
                    ->deselectRecordsAfterCompletion()
                    ->action(fn (Collection $records, array $data) => $this->permitir(
                        $records->filter(fn (Sku $sku): bool => $this->cliente()->avisoDe($sku) !== null)->modelKeys(),
                        $data['motivo'],
                    )),
                BulkAction::make('quitarVarios')
                    ->label('Quitar a este cliente')
                    ->icon(Heroicon::XMark)
                    ->color('danger')
                    ->authorize(fn (): bool => $this->puedeCambiar())
                    ->requiresConfirmation()
                    ->deselectRecordsAfterCompletion()
                    ->action(fn (Collection $records) => $this->quitar($records->modelKeys())),
            ])
            ->emptyStateHeading('Este cliente no tiene productos')
            ->emptyStateDescription(fn (): ?string => $this->puedeCambiar() ? 'Asígnele una lista en "Editar cliente" o agréguelos aquí.' : null);
    }

    /** Lo que se le quitó no sale en la tabla, así que se dice arriba. */
    private function descripcion(): ?string
    {
        $quitados = $this->cliente()->excepciones()->activos()->wherePivot('excepcion', ExcepcionProducto::Quitado->value)->orderBy('codigo')->pluck('codigo');

        return implode(' ', array_filter([
            $this->puedeCambiar() ? 'Lo que cambie aquí vale solo para este cliente.' : null,
            $quitados->isEmpty() ? null : 'De su lista se le quitaron: '.$quitados->take(10)->implode(', ').($quitados->count() > 10 ? ' y '.($quitados->count() - 10).' más' : '').'.',
        ])) ?: null;
    }

    /** @param  list<int>  $ids */
    private function ponerFactor(array $ids, string|float|int|null $factor): void
    {
        $this->cliente()->ponerFactor($ids, blank($factor) ? null : (float) $factor);
        $this->avisar('Precios de este cliente actualizados');
    }

    /** @param  list<int>  $ids */
    private function permitir(array $ids, ?string $motivo): void
    {
        $this->cliente()->permitirProductos($ids, $motivo);
        $this->noCorresponden = null;
        $this->avisar('Permitido solo a este cliente');
    }

    private static function campoMotivo(): TextInput
    {
        return TextInput::make('motivo')
            ->label('Motivo')
            ->maxLength(255)
            ->placeholder('Pidió la caneca con etiqueta genérica')
            ->helperText('Opcional. Queda junto al producto y en el historial, para que se entienda después.');
    }

    /** @param  list<int>  $ids */
    private function quitar(array $ids): void
    {
        $this->cliente()->quitarProductos($ids);
        $this->noCorresponden = null;
        $this->avisar('Productos quitados a este cliente');
    }

    private function avisar(string $mensaje): void
    {
        Notification::make()->success()->title($mensaje)->send();
    }

    /** @return Lista<int, ClientType> el suyo, o ninguno si no está asignado */
    private function tipos(): Lista
    {
        return collect([$this->cliente()->user->tipo_cliente])->filter();
    }

    private function cuantosNoCorresponden(): int
    {
        return $this->noCorresponden ??= $this->tipos()->isEmpty() ? 0 : $this->cliente()->productos()->conAvisoPara($this->tipos())->whereNotIn('skus.id', $this->cliente()->permitidos())->count();
    }

    private function puedeCambiar(): bool
    {
        return auth()->user()->can('update', $this->cliente());
    }

    private function cliente(): Cliente
    {
        /** @var Cliente */
        return $this->getRecord();
    }
}
