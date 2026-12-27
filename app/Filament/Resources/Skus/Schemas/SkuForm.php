<?php

namespace App\Filament\Resources\Skus\Schemas;

use App\Enums\EstadoSku;
use App\Enums\PrecioPor;
use App\Enums\TarifaIva;
use App\Filament\Forms\Aviso;
use App\Filament\Forms\CampoCatalogo;
use App\Filament\Resources\Skus\Tables\SkusTable;
use App\Models\Etiqueta;
use App\Models\Sku;
use App\Support\PesoSku;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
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
                            ->helperText('Si trae varios productos, escriba aquí cuáles y cuántos.')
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
                Section::make('Precio y volumen')
                    ->description('Es el precio de partida. Las listas de cada zona y los precios especiales de un cliente se calcularán desde aquí.')
                    ->columnSpanFull()
                    ->columns(2)
                    ->schema([
                        Select::make('precio_por')
                            ->label('El precio es por')
                            ->options(PrecioPor::class)
                            ->default(PrecioPor::Unidad)
                            ->required()
                            ->native(false)
                            ->live()
                            ->afterStateUpdated(fn (Get $get, Set $set, HasSchemas $livewire) => self::proponerPeso($get, $set, $livewire))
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
                            ->label(fn (Get $get): string => self::esGranel($get)
                                ? 'Precio base por '.self::enum(PrecioPor::class, $get('precio_por'))->value.', sin IVA'
                                : 'Precio base, sin IVA')
                            ->numeric()
                            ->prefix('$')
                            ->step(0.001)
                            ->minValue(0)
                            ->maxValue(self::PRECIO_MAXIMO)
                            // Los importados pueden no traerlo: al editar se avisa, sin impedir corregir otro dato.
                            ->required(fn (string $operation): bool => $operation === 'create')
                            ->live(debounce: 500),
                        Select::make('iva')
                            ->label('IVA')
                            ->options(TarifaIva::class)
                            ->default(TarifaIva::General)
                            ->required()
                            ->native(false)
                            ->live(),
                        TextInput::make('peso_kg')
                            ->label('Volumen para el flete')
                            ->numeric()
                            ->step(0.001)
                            ->minValue(0)
                            ->maxValue(9999999.999)
                            // Los importados pueden no traerlo: al editar se avisa, sin impedir corregir otro dato.
                            ->required(fn (string $operation): bool => $operation === 'create')
                            ->live(debounce: 500)
                            ->helperText('El flete por kilo se multiplica por este número. Se propone solo: de un galón para abajo es 1; si trae más, son sus kilos (1 litro = 1 kilo). Puede cambiarlo.'),
                        Aviso::make('Falta el precio')
                            ->key('avisoPrecio')
                            ->description('Este SKU no se podrá vender hasta que tenga un precio base. Escríbalo arriba, sin IVA.')
                            ->visible(fn (Get $get, string $operation): bool => $operation === 'edit' && blank($get('precio_base'))),
                        Aviso::make('Falta el volumen')
                            ->key('avisoPeso')
                            ->description(fn (Get $get): string => 'Sin el volumen, el sistema no podrá sumar el flete. '.(($peso = self::pesoPropuesto($get)) === null
                                ? 'Escríbalo arriba.'
                                : 'Por lo que trae sería '.SkusTable::numero($peso).'. Si es correcto, úselo; si no, escríbalo arriba.'))
                            ->visible(fn (Get $get, string $operation): bool => $operation === 'edit' && self::faltaPeso($get))
                            ->actions([
                                Action::make('usarPesoPropuesto')
                                    ->label(fn (Get $get): string => 'Usar '.SkusTable::numero((float) self::pesoPropuesto($get)))
                                    ->button()
                                    ->visible(fn (Get $get): bool => self::pesoPropuesto($get) !== null)
                                    ->action(fn (Get $get, Set $set) => $set('peso_kg', self::pesoPropuesto($get))),
                            ]),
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
        return blank($get('peso_kg'));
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

        return new Sku([
            'precio_por' => self::enum(PrecioPor::class, $get('precio_por')) ?? PrecioPor::Unidad,
            'iva' => self::enum(TarifaIva::class, $get('iva')) ?? TarifaIva::General,
            'precio_base' => $numero('precio_base'),
            'contenido' => $numero('contenido'),
            'peso_kg' => $numero('peso_kg'),
        ]);
    }

    private static function resumen(Sku $sku): string
    {
        return 'Precio de venta: '.SkusTable::dinero($sku->precio()).' sin IVA, '.SkusTable::total($sku->precioConIva()).' con IVA';
    }

    /** De dónde sale el precio de un SKU a granel. */
    private static function detalle(Sku $sku): ?string
    {
        return $sku->precio_por === PrecioPor::Unidad
            ? null
            : SkusTable::dinero((float) $sku->precio_base).' × '.SkusTable::numero((float) $sku->contenido)." {$sku->precio_por->abreviatura()}.";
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

    private static function esGranel(Get $get): bool
    {
        return ! in_array(self::enum(PrecioPor::class, $get('precio_por')), [null, PrecioPor::Unidad], true);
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
