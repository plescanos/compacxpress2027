<?php

namespace App\Filament\Resources\Skus\Schemas;

use App\Enums\EstadoSku;
use App\Enums\PrecioKit;
use App\Enums\PrecioPor;
use App\Enums\TarifaIva;
use App\Enums\TipoSku;
use App\Filament\Forms\Aviso;
use App\Filament\Forms\CampoCatalogo;
use App\Filament\Resources\Skus\Tables\SkusTable;
use App\Models\Etiqueta;
use App\Models\Sku;
use App\Models\SkuComponente;
use App\Support\PesoSku;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class SkuForm
{
    private const PRECIO_MAXIMO = 999999999.999;

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Datos del SKU')
                    ->columnSpanFull()
                    ->columns(2)
                    ->schema([
                        Radio::make('tipo')
                            ->label('¿Qué es?')
                            ->options(TipoSku::class)
                            ->default(TipoSku::Simple)
                            ->required()
                            ->live()
                            ->disabled(fn (?Sku $record): bool => self::kitsQueLoUsan($record)->isNotEmpty())
                            ->helperText(fn (?Sku $record): ?string => self::kitsQueLoUsan($record)->isNotEmpty()
                                ? 'No se puede convertir en kit porque ya es parte de otro kit.'
                                : null)
                            ->columnSpanFull(),
                        TextInput::make('nombre')
                            ->label('Nombre')
                            ->required()
                            ->maxLength(255)
                            ->columnSpanFull(),
                        TextInput::make('codigo')
                            ->label('Código')
                            ->required()
                            ->maxLength(45)
                            ->live(onBlur: true)
                            ->afterStateUpdated(function (TextInput $component, ?string $state, ?Sku $record): void {
                                $component->state(Sku::normalizarCodigo($state));

                                $livewire = $component->getLivewire();
                                $livewire->resetErrorBag($component->getStatePath());

                                if (($error = self::codigoRepetido($state, $record)) !== null) {
                                    $livewire->addError($component->getStatePath(), $error);
                                }
                            })
                            ->rule(fn (?Sku $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                                if (($error = self::codigoRepetido($value, $record)) !== null) {
                                    $fail($error);
                                }
                            })
                            ->helperText('Escriba el mismo código que usa en sus facturas. No se puede repetir.'),
                        Select::make('estado')
                            ->label('Estado')
                            ->options(EstadoSku::class)
                            ->default(EstadoSku::Activo)
                            ->required()
                            ->native(false)
                            ->live()
                            ->helperText('Uno inactivo no se podrá pedir en órdenes nuevas.'),
                        Aviso::make('Está cambiando el código de este SKU')
                            ->key('avisoCodigoSku')
                            ->description(fn (?Sku $record): string => "Antes era {$record?->codigo}. Si el anterior ya consta en facturas u otros documentos, conviene mantenerlo.")
                            ->visible(fn (Get $get, ?Sku $record): bool => $record !== null
                                && filled($get('codigo'))
                                && Sku::normalizarCodigo($get('codigo')) !== $record->codigo)
                            ->actions([
                                Action::make('mantenerCodigoSku')
                                    ->label(fn (?Sku $record): string => "Volver a {$record?->codigo}")
                                    ->button()
                                    ->action(function (Set $set, Sku $record, $livewire): void {
                                        $set('codigo', $record->codigo);
                                        $livewire->resetErrorBag('data.codigo');
                                    }),
                            ]),
                        Aviso::make('Este SKU es parte de un kit activo')
                            ->key('avisoInactivo')
                            ->description(fn (?Sku $record): string => 'Si lo desactiva, revise también: '.self::nombres(self::kitsActivos($record)).'. Quite este SKU del kit o desactive el kit, para no vender algo que ya no hay.')
                            ->visible(fn (Get $get, ?Sku $record): bool => self::enum(EstadoSku::class, $get('estado')) === EstadoSku::Inactivo
                                && self::kitsActivos($record)->isNotEmpty()),
                        CampoCatalogo::make('categoria')
                            ->label('Categoría')
                            ->required(),
                        CampoCatalogo::make('presentacion')
                            ->label('Presentación')
                            ->live()
                            ->afterStateUpdated(fn (Get $get, Set $set, HasSchemas $livewire) => self::proponerPeso($get, $set, $livewire))
                            ->helperText('Cómo viene: galón, caneca 20 L, caja x 12...'),
                        CampoCatalogo::make('marca')
                            ->label('Marca'),
                        CampoCatalogo::make('grupo')
                            ->label('Grupo')
                            ->helperText('Opcional. Reúne varias categorías.'),
                        TagsInput::make('etiquetas')
                            ->label('Etiquetas')
                            ->placeholder('Escriba una y presione Enter')
                            ->suggestions(fn (): array => array_values(Etiqueta::enUso()))
                            ->splitKeys([','])
                            ->nestedRecursiveRules(['max:'.Etiqueta::LARGO_MAXIMO])
                            ->afterStateHydrated(fn (TagsInput $component, ?Sku $record): TagsInput => $component->state($record?->etiquetas->pluck('nombre')->all() ?? []))
                            ->dehydrated(false)
                            ->saveRelationshipsUsing(fn (Sku $record, ?array $state): bool => $record->etiquetar($state ?? []))
                            ->helperText('Opcional. Puede poner varias, como Promoción o Envases. Sirven para buscar y filtrar SKU.')
                            ->columnSpanFull(),
                        Textarea::make('descripcion')
                            ->label('Descripción')
                            ->rows(2)
                            ->maxLength(1000)
                            ->columnSpanFull(),
                        FileUpload::make('foto')
                            ->label('Foto')
                            ->disk(Sku::DISCO_FOTOS)
                            ->directory('skus')
                            ->visibility('public')
                            ->image()
                            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                            ->maxSize(2048)
                            ->helperText('JPG, PNG o WEBP, de hasta 2 MB.')
                            ->columnSpanFull(),
                    ]),
                Section::make('Qué contiene el kit')
                    ->description('Elija los SKU y cuántas unidades lleva cada uno. Si falta alguno, créelo primero como producto.')
                    ->columnSpanFull()
                    ->visible(fn (Get $get): bool => self::esKit($get))
                    ->schema([
                        Repeater::make('componentes')
                            ->hiddenLabel()
                            ->relationship('componentes')
                            ->table([
                                TableColumn::make('SKU'),
                                TableColumn::make('Cantidad')->width('9rem'),
                            ])
                            ->schema([
                                Select::make('componente_id')
                                    ->label('SKU')
                                    ->options(fn (?SkuComponente $record): array => self::componentesPosibles($record))
                                    ->searchable()
                                    ->required()
                                    ->live()
                                    ->disableOptionsWhenSelectedInSiblingRepeaterItems(),
                                TextInput::make('cantidad')
                                    ->label('Cantidad')
                                    ->integer()
                                    ->default(1)
                                    ->minValue(1)
                                    ->maxValue(100000)
                                    ->required()
                                    ->live(onBlur: true),
                            ])
                            ->minItems(1)
                            ->defaultItems(1)
                            ->reorderable(false)
                            ->addActionLabel('Agregar otro SKU'),
                        Aviso::make('El kit tiene algo inactivo')
                            ->key('avisoComponenteInactivo')
                            ->description(fn (Get $get): string => 'Ya no se vende por separado: '.self::nombres(self::componentesInactivos($get)).'. Cámbielo por otro o desactive el kit.')
                            ->visible(fn (Get $get): bool => self::componentesInactivos($get)->isNotEmpty()),
                    ]),
                Section::make('Precio y peso')
                    ->description('Es el precio de partida. Las listas de cada zona y los precios especiales de un cliente se calcularán desde aquí.')
                    ->columnSpanFull()
                    ->columns(2)
                    ->schema([
                        Radio::make('precio_kit')
                            ->label('¿Cuál es el precio del kit?')
                            ->options(PrecioKit::class)
                            ->default(PrecioKit::Suma)
                            ->required()
                            ->live()
                            ->visible(fn (Get $get): bool => self::esKit($get))
                            ->columnSpanFull(),
                        Select::make('precio_por')
                            ->label('El precio es por')
                            ->options(PrecioPor::class)
                            ->default(PrecioPor::Unidad)
                            ->required()
                            ->native(false)
                            ->live()
                            ->afterStateUpdated(fn (Get $get, Set $set, HasSchemas $livewire) => self::proponerPeso($get, $set, $livewire))
                            ->visible(fn (Get $get): bool => ! self::esKit($get))
                            ->helperText('Elija kilo o litro si se vende a granel: el sistema multiplica por el contenido.'),
                        TextInput::make('contenido')
                            ->label('Contenido del envase')
                            ->numeric()
                            ->step(0.001)
                            ->minValue(0.001)
                            ->maxValue(9999999.999)
                            ->suffix(fn (Get $get): string => self::enum(PrecioPor::class, $get('precio_por'))?->abreviatura() ?? '')
                            ->required()
                            ->live(debounce: 500)
                            ->afterStateUpdated(fn (Get $get, Set $set, HasSchemas $livewire) => self::proponerPeso($get, $set, $livewire))
                            ->visible(fn (Get $get): bool => self::esGranel($get))
                            ->helperText('Cuántos kilos o litros trae.'),
                        TextInput::make('precio_base')
                            ->label(fn (Get $get): string => match (true) {
                                self::esKit($get) => 'Precio del kit, sin IVA',
                                self::esGranel($get) => 'Precio base por '.self::enum(PrecioPor::class, $get('precio_por'))->value.', sin IVA',
                                default => 'Precio base, sin IVA',
                            })
                            ->numeric()
                            ->prefix('$')
                            ->step(0.001)
                            ->minValue(0)
                            ->maxValue(self::PRECIO_MAXIMO)
                            ->required()
                            ->live(debounce: 500)
                            ->visible(fn (Get $get): bool => ! self::sumaComponentes($get)),
                        Select::make('iva')
                            ->label('IVA')
                            ->options(TarifaIva::class)
                            ->default(TarifaIva::General)
                            ->required()
                            ->native(false)
                            ->live()
                            ->visible(fn (Get $get): bool => ! self::sumaComponentes($get)),
                        TextInput::make('peso_kg')
                            ->label('Peso')
                            ->numeric()
                            ->suffix('kg')
                            ->step(0.001)
                            ->minValue(0)
                            ->maxValue(9999999.999)
                            // Los importados pueden no traerlo: al editar se avisa, sin impedir corregir otro dato.
                            ->required(fn (string $operation): bool => $operation === 'create')
                            ->live(debounce: 500)
                            ->visible(fn (Get $get): bool => ! self::esKit($get))
                            ->helperText('En kilos. De aquí sale el flete. Se propone solo con 1 litro = 1 kilo; puede cambiarlo.'),
                        TextInput::make('pvp_base')
                            ->label('PVP base (opcional)')
                            ->numeric()
                            ->prefix('$')
                            ->step(0.001)
                            ->minValue(0)
                            ->maxValue(self::PRECIO_MAXIMO)
                            ->helperText('Precio sugerido al consumidor final. No es lo que paga su cliente.'),
                        Aviso::make('Falta el peso')
                            ->key('avisoPeso')
                            ->description(fn (Get $get): string => 'Sin el peso, el sistema no podrá sumar el flete. '.(($peso = self::pesoPropuesto($get)) === null
                                ? 'Escríbalo arriba, en kilos.'
                                : 'Por su contenido serían '.SkusTable::numero($peso).' kg (1 litro = 1 kilo). Si es correcto, úselo; si no, escríbalo arriba.'))
                            ->visible(fn (Get $get, string $operation): bool => $operation === 'edit' && self::faltaPeso($get))
                            ->actions([
                                Action::make('usarPesoPropuesto')
                                    ->label(fn (Get $get): string => 'Usar '.SkusTable::numero((float) self::pesoPropuesto($get)).' kg')
                                    ->button()
                                    ->visible(fn (Get $get): bool => self::pesoPropuesto($get) !== null)
                                    ->action(fn (Get $get, Set $set) => $set('peso_kg', self::pesoPropuesto($get))),
                            ]),
                        Aviso::make('Este precio también cambia el de otros kits')
                            ->key('avisoKits')
                            ->description(fn (?Sku $record): string => 'Al guardar, cambia solo el precio de: '.self::nombres(self::kitsQueSuman($record)).'. Los kits con precio propio no cambian.')
                            ->visible(fn (Get $get, ?Sku $record): bool => $record !== null
                                && self::vistaPrevia($get)->precio() !== $record->precio()
                                && self::kitsQueSuman($record)->isNotEmpty()),
                        Callout::make(fn (Get $get): string => self::resumen(self::vistaPrevia($get)))
                            ->key('resumenPrecio')
                            ->info()
                            ->description(fn (Get $get): ?string => self::detalle(self::vistaPrevia($get)))
                            ->visible(fn (Get $get): bool => self::vistaPrevia($get)->precio() !== null)
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    /** Al crear, llena el peso con la propuesta, sin pisar uno escrito a mano. Al editar se ofrece con un botón. */
    private static function proponerPeso(Get $get, Set $set, HasSchemas $livewire): void
    {
        // A granel, el contenido del envase sale de la presentación si todavía no se escribió.
        if (self::esGranel($get) && blank($get('contenido')) && filled($get('presentacion'))) {
            $set('contenido', PesoSku::contenido($get('presentacion')));
        }

        if (! property_exists($livewire, 'pesoPropuesto')) {
            return;
        }

        $actual = $get('peso_kg');

        if (filled($actual) && (float) $actual !== $livewire->pesoPropuesto) {
            return;
        }

        $livewire->pesoPropuesto = self::pesoPropuesto($get);
        $set('peso_kg', $livewire->pesoPropuesto);
    }

    private static function pesoPropuesto(Get $get): ?float
    {
        return PesoSku::proponer(...self::datosDelPeso($get));
    }

    private static function faltaPeso(Get $get): bool
    {
        return ! self::esKit($get) && blank($get('peso_kg'));
    }

    /** @return array{0: ?string, 1: PrecioPor, 2: ?float} */
    private static function datosDelPeso(Get $get): array
    {
        return [
            $get('presentacion'),
            self::enum(PrecioPor::class, $get('precio_por')) ?? PrecioPor::Unidad,
            is_numeric($get('contenido')) ? (float) $get('contenido') : null,
        ];
    }

    /** El SKU como quedaría con lo escrito hasta ahora, para que el cálculo sea el mismo del modelo. */
    private static function vistaPrevia(Get $get): Sku
    {
        $numero = fn (string $campo): ?float => is_numeric($get($campo)) ? (float) $get($campo) : null;

        $sku = new Sku([
            'tipo' => self::enum(TipoSku::class, $get('tipo')) ?? TipoSku::Simple,
            'precio_kit' => self::enum(PrecioKit::class, $get('precio_kit')),
            'precio_por' => self::esKit($get) ? PrecioPor::Unidad : self::enum(PrecioPor::class, $get('precio_por')) ?? PrecioPor::Unidad,
            'iva' => self::enum(TarifaIva::class, $get('iva')) ?? TarifaIva::General,
            'precio_base' => $numero('precio_base'),
            'contenido' => $numero('contenido'),
            'peso_kg' => $numero('peso_kg'),
        ]);

        return $sku->setRelation('componentes', self::lineas($get));
    }

    /** @return Collection<int, SkuComponente> líneas escritas en el formulario, con su SKU */
    private static function lineas(Get $get): Collection
    {
        if (! self::esKit($get)) {
            return new Collection;
        }

        $lineas = collect($get('componentes') ?? [])->filter(fn (array $linea): bool => filled($linea['componente_id'] ?? null));
        $skus = Sku::query()->findMany($lineas->pluck('componente_id'))->keyBy('id');

        return new Collection($lineas
            ->map(fn (array $linea): SkuComponente => (new SkuComponente(['cantidad' => (int) ($linea['cantidad'] ?? 0)]))
                ->setRelation('componente', $skus->get($linea['componente_id'])))
            ->values()
            ->all());
    }

    private static function resumen(Sku $sku): string
    {
        return 'Precio de venta: '.SkusTable::dinero($sku->precio()).' sin IVA, '.SkusTable::total($sku->precioConIva()).' con IVA';
    }

    private static function detalle(Sku $sku): ?string
    {
        $peso = $sku->peso();
        $partes = [];

        if ($sku->precio_por !== PrecioPor::Unidad) {
            $partes[] = SkusTable::dinero((float) $sku->precio_base).' × '.SkusTable::numero((float) $sku->contenido)." {$sku->precio_por->abreviatura()}.";
        }
        if ($sku->esKit() && ! $sku->sumaComponentes() && ($separado = $sku->precioPorSeparado()) !== null) {
            $diferencia = round($separado - $sku->precio(), 3);
            $partes[] = 'Por separado costaría '.SkusTable::dinero($separado).' sin IVA'.match (true) {
                $diferencia > 0 => ': el kit ahorra '.SkusTable::dinero($diferencia).'.',
                $diferencia < 0 => ': el kit cuesta '.SkusTable::dinero(-$diferencia).' más. Revise si es correcto.',
                default => ', igual que el kit.',
            };
        }
        if ($sku->esKit()) {
            $partes[] = $peso === null
                ? 'Falta el peso de algún componente: sin él no se podrá sumar el transporte.'
                : 'Peso del kit: '.SkusTable::numero($peso).' kg, sumando lo que contiene.';
        }

        return $partes === [] ? null : implode(' ', $partes);
    }

    private static function codigoRepetido(?string $codigo, ?Sku $record): ?string
    {
        $codigo = Sku::normalizarCodigo($codigo);

        $otro = $codigo === null ? null : Sku::query()
            ->where('codigo', $codigo)
            ->when($record, fn (Builder $query, Sku $record): Builder => $query->whereKeyNot($record->getKey()))
            ->first();

        return $otro === null ? null : "El código {$codigo} ya es de \"{$otro->nombre}\" ({$otro->estado->value}). Use otro o edite ese SKU.";
    }

    /** @return array<int, string> productos activos y el ya elegido, aunque hoy esté inactivo; un kit no lleva otro kit */
    private static function componentesPosibles(?SkuComponente $linea): array
    {
        return Sku::query()
            ->where('tipo', TipoSku::Simple)
            ->where(fn (Builder $query): Builder => $query
                ->activos()
                ->when($linea?->componente_id, fn (Builder $query, int $id): Builder => $query->orWhere('id', $id)))
            ->when($linea?->kit_id, fn (Builder $query, int $id): Builder => $query->whereKeyNot($id))
            ->with('datosPresentacion')
            ->orderBy('nombre')
            ->get()
            ->mapWithKeys(fn (Sku $sku): array => [$sku->id => trim("{$sku->codigo} · {$sku->nombre} {$sku->datosPresentacion?->nombre}")])
            ->all();
    }

    /** @return Collection<int, Sku> */
    private static function componentesInactivos(Get $get): Collection
    {
        return new Collection(self::lineas($get)
            ->map(fn (SkuComponente $linea): ?Sku => $linea->componente)
            ->filter(fn (?Sku $sku): bool => $sku?->estado === EstadoSku::Inactivo)
            ->all());
    }

    /** @return Collection<int, Sku> */
    private static function kitsQueLoUsan(?Sku $record): Collection
    {
        return $record === null ? new Collection : $record->kits;
    }

    /** @return Collection<int, Sku> */
    private static function kitsActivos(?Sku $record): Collection
    {
        return self::kitsQueLoUsan($record)->filter(fn (Sku $kit): bool => $kit->estado === EstadoSku::Activo);
    }

    /** @return Collection<int, Sku> */
    private static function kitsQueSuman(?Sku $record): Collection
    {
        return self::kitsQueLoUsan($record)->filter(fn (Sku $kit): bool => $kit->sumaComponentes());
    }

    /** @param  Collection<int, Sku>  $skus */
    private static function nombres(Collection $skus): string
    {
        return $skus->map(fn (Sku $sku): string => "{$sku->nombre} ({$sku->codigo})")->join(', ', ' y ');
    }

    private static function esKit(Get $get): bool
    {
        return self::enum(TipoSku::class, $get('tipo')) === TipoSku::Kit;
    }

    private static function sumaComponentes(Get $get): bool
    {
        return self::esKit($get) && self::enum(PrecioKit::class, $get('precio_kit')) !== PrecioKit::Propio;
    }

    private static function esGranel(Get $get): bool
    {
        return ! self::esKit($get) && ! in_array(self::enum(PrecioPor::class, $get('precio_por')), [null, PrecioPor::Unidad], true);
    }

    /**
     * El formulario entrega a veces el enum y a veces su texto.
     *
     * @template T of BackedEnum
     *
     * @param  class-string<T>  $enum
     * @return ?T
     */
    private static function enum(string $enum, mixed $valor): ?BackedEnum
    {
        return is_string($valor) ? $enum::tryFrom($valor) : $valor;
    }
}
