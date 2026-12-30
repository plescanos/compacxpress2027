<?php

namespace App\Filament\Resources\Skus\Schemas;

use App\Enums\EstadoSku;
use App\Enums\PrecioPor;
use App\Enums\TarifaIva;
use App\Filament\Forms\Aviso;
use App\Filament\Forms\CampoCaracteristicas;
use App\Filament\Forms\CampoCatalogo;
use App\Filament\Resources\Armados\ArmadoResource;
use App\Filament\Resources\Skus\SkuResource;
use App\Filament\Resources\Skus\Tables\SkusTable;
use App\Models\Armado;
use App\Models\Etiqueta;
use App\Models\Sku;
use App\Support\Catalogo;
use App\Support\Diferencial;
use App\Support\Mayusculas;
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
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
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
                            ->live(onBlur: true)
                            ->afterStateUpdated(function (?string $state, ?string $old, Get $get, Set $set): void {
                                $set('nombre', Mayusculas::texto($state));
                                self::proponerArmado([$get('codigo'), $old], [$get('codigo'), $state], $get, $set);
                            })
                            ->rule(fn (Get $get, ?Sku $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get, $record): void {
                                if (($error = self::nombreSinDiferencial($get, $record)) !== null) {
                                    $fail($error);
                                }
                            })
                            ->helperText('Se guarda en mayúsculas, menos las unidades (ml, gr, kg). Puede repetirse solo si algo distingue al SKU: '.Diferencial::LISTA.'.')
                            ->columnSpanFull(),
                        Aviso::make('Nombre repetido')
                            ->key('avisoNombreRepetido')
                            ->danger()
                            ->description(fn (Get $get, ?Sku $record): ?string => self::nombreSinDiferencial($get, $record))
                            ->visible(fn (Get $get, ?Sku $record, string $operation): bool => $operation !== 'view' && self::identico($get, $record) !== null)
                            ->actions([
                                Action::make('agregarDiferencial')
                                    ->label('Agregar un diferencial')
                                    ->button()
                                    ->modalHeading('Agregar un diferencial')
                                    ->modalDescription('Cambie al menos un dato para distinguirlo del otro SKU.')
                                    ->modalSubmitActionLabel('Usar estos datos')
                                    ->fillForm(fn (Get $get): array => collect(['nombre', 'presentacion', 'peso_kg', 'marca', 'caracteristicas'])->mapWithKeys(fn (string $campo): array => [$campo => $get($campo)])->all())
                                    ->schema(self::camposDelDiferencial())
                                    ->action(function (array $data, Get $get, Set $set, HasSchemas $livewire): void {
                                        $pesoAnterior = $get('peso_kg');

                                        foreach ($data as $campo => $valor) {
                                            $set($campo, $valor);
                                        }
                                        if ((string) $data['peso_kg'] === (string) $pesoAnterior) {
                                            self::proponerPeso($get, $set, $livewire);
                                        }

                                        $livewire->resetErrorBag('data.nombre');
                                    }),
                                // En otra pestaña, para no perder lo que ya se escribió.
                                Action::make('editarSkuConMismoNombre')
                                    ->label('Editar el SKU que ya lo tiene')
                                    ->button()
                                    ->color('gray')
                                    ->url(fn (Get $get, ?Sku $record): ?string => ($otro = self::identico($get, $record)) === null ? null : SkuResource::getUrl('edit', ['record' => $otro]))
                                    ->openUrlInNewTab(),
                            ]),
                        Callout::make('Mismo nombre, con diferencial')
                            ->key('avisoDiferencial')
                            ->info()
                            ->columnSpanFull()
                            ->description(fn (Get $get, ?Sku $record): ?string => self::diferencias($get, $record))
                            ->visible(fn (Get $get, ?Sku $record, string $operation): bool => $operation !== 'view' && self::identico($get, $record) === null && self::diferencias($get, $record) !== null),
                        TextInput::make('codigo')
                            ->label('Código')
                            ->required()
                            ->maxLength(45)
                            ->live(onBlur: true)
                            ->afterStateUpdated(function (TextInput $component, ?string $state, ?string $old, ?Sku $record, Get $get, Set $set): void {
                                self::proponerArmado([$old, $get('nombre')], [$state, $get('nombre')], $get, $set);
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
                        Aviso::make('Código repetido')
                            ->key('avisoCodigoRepetido')
                            ->danger()
                            ->description(fn (Get $get, ?Sku $record): ?string => self::codigoRepetido($get('codigo'), $record))
                            ->visible(fn (Get $get, ?Sku $record, string $operation): bool => $operation !== 'view' && self::duenioDelCodigo($get('codigo'), $record) !== null)
                            ->actions([
                                Action::make('usarCodigoLibre')
                                    ->label(fn (Get $get): string => 'Usar '.Sku::siguienteCodigo((string) $get('codigo')))
                                    ->button()
                                    ->action(fn (Get $get, Set $set, HasSchemas $livewire) => self::cambiarCodigo(Sku::siguienteCodigo((string) $get('codigo')), $set, $livewire)),
                                Action::make('escribirOtroCodigo')
                                    ->label('Escribir otro código')
                                    ->button()
                                    ->color('gray')
                                    ->modalHeading('Escribir otro código')
                                    ->modalSubmitActionLabel('Usar este código')
                                    ->modalWidth(Width::Medium)
                                    ->fillForm(fn (Get $get): array => ['nuevo' => $get('codigo')])
                                    ->schema(fn (?Sku $record): array => [
                                        TextInput::make('nuevo')
                                            ->label('Código')
                                            ->required()
                                            ->maxLength(45)
                                            ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                                                if (($error = self::codigoRepetido($value, $record)) !== null) {
                                                    $fail($error);
                                                }
                                            }),
                                    ])
                                    ->action(fn (array $data, Set $set, HasSchemas $livewire) => self::cambiarCodigo($data['nuevo'], $set, $livewire)),
                                // En otra pestaña, para no perder lo que ya se escribió.
                                Action::make('editarSkuRepetido')
                                    ->label('Editar el SKU que ya lo tiene')
                                    ->button()
                                    ->color('gray')
                                    ->url(fn (Get $get, ?Sku $record): ?string => ($otro = self::duenioDelCodigo($get('codigo'), $record)) === null ? null : SkuResource::getUrl('edit', ['record' => $otro]))
                                    ->openUrlInNewTab(),
                            ]),
                        Aviso::make('Está cambiando el código de este SKU')
                            ->key('avisoCodigoSku')
                            ->description(fn (?Sku $record): string => "Antes era {$record?->codigo}. Si el anterior ya consta en facturas u otros documentos, conviene mantenerlo.")
                            ->visible(fn (Get $get, ?Sku $record): bool => $record !== null
                                && filled($get('codigo'))
                                && Sku::normalizarCodigo($get('codigo')) !== $record->codigo
                                && self::duenioDelCodigo($get('codigo'), $record) === null)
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
                            ->label('Marca')
                            ->live(),
                        CampoCatalogo::make('grupo')
                            ->label('Grupo')
                            ->helperText('Opcional. Reúne varias categorías.'),
                        CampoCaracteristicas::make('caracteristicas')
                            ->columnSpanFull(),
                        Select::make('armado')
                            ->label('Envase')
                            ->options(fn (): array => Armado::opciones())
                            ->searchable()
                            ->live()
                            ->placeholder('No es una caneca')
                            ->helperText('Se propone solo por los tres últimos números del código: C-DA09-004 viene en el 004. Corríjalo si no es el que lleva.'),
                        ArmadoResource::campoTipos()
                            ->label('Para quién es, solo este SKU')
                            ->live()
                            ->placeholder(fn (Get $get): string => 'Como su envase: '.(Armado::query()->firstWhere('terminacion', $get('armado'))?->paraQuien() ?? 'todos'))
                            ->helperText('Opcional. Elija aquí solo si este SKU es una excepción. El sistema avisa si lo tiene un cliente de otro tipo, pero no se lo quita.'),
                        TagsInput::make('etiquetas')
                            ->label('Etiquetas para buscar')
                            ->placeholder('Escriba una y presione Enter')
                            ->suggestions(fn (): array => array_values(Etiqueta::enUso()))
                            ->splitKeys([','])
                            ->nestedRecursiveRules(['max:'.Etiqueta::LARGO_MAXIMO])
                            ->afterStateHydrated(fn (TagsInput $component, ?Sku $record): TagsInput => $component->state($record?->etiquetas->pluck('nombre')->all() ?? []))
                            ->dehydrated(false)
                            ->saveRelationshipsUsing(fn (Sku $record, ?array $state): bool => $record->etiquetar($state ?? []))
                            ->helperText('Opcional. Puede poner varias, como Promoción o Envases. Son palabras para buscar y filtrar SKU, no la etiqueta que lleva el envase.')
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
                    ->description('Es el precio de partida. Los precios de cada cliente se calculan desde aquí.')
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
                        TextInput::make('pvp')
                            ->label(fn (Get $get): string => self::esGranel($get)
                                ? 'PVP por '.self::enum(PrecioPor::class, $get('precio_por'))->value.', con IVA incluido'
                                : 'PVP, con IVA incluido')
                            ->helperText('Escriba el precio final. El sistema separa el IVA solo.')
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
                        TextInput::make('factor_flete')
                            ->label('Factor de flete')
                            ->numeric()
                            ->step(0.001)
                            ->minValue(0)
                            ->maxValue(Sku::FACTOR_FLETE_MAXIMO)
                            ->default(1)
                            ->required()
                            ->live(debounce: 500)
                            ->formatStateUsing(fn (mixed $state): mixed => is_numeric($state) ? (float) $state : $state)
                            ->helperText('Cuánto del flete paga este SKU: 1 es el flete normal, 0 es sin flete, 0.5 es la mitad y 2 es el doble. Es el valor inicial: cada lista de productos o cliente puede tener otro.'),
                        Aviso::make('Falta el precio')
                            ->key('avisoPrecio')
                            ->description('Este SKU no se podrá vender hasta que tenga un PVP. Escríbalo arriba, con el IVA incluido.')
                            ->visible(fn (Get $get, string $operation): bool => $operation === 'edit' && blank($get('pvp'))),
                        Aviso::make('Falta el volumen')
                            ->key('avisoPeso')
                            ->description(fn (Get $get): string => 'Sin el volumen, el sistema no podrá sumar el flete. '.(($peso = self::pesoPropuesto($get)) === null
                                ? 'Escríbalo arriba.'
                                : 'Por lo que trae sería '.SkusTable::numero($peso).'. Si es correcto, úselo; si no, escríbalo arriba.'))
                            ->visible(fn (Get $get, string $operation): bool => $operation === 'edit' && self::faltaPeso($get) && ! self::sinFlete($get))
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
                            ->visible(fn (Get $get): bool => self::vistaPrevia($get)->precioConIva() !== null)
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    /**
     * El armado sigue al código y al nombre mientras sea el que ellos proponen; uno elegido a mano se queda.
     *
     * @param  array{0: ?string, 1: ?string}  $antes  código y nombre
     * @param  array{0: ?string, 1: ?string}  $ahora
     */
    private static function proponerArmado(array $antes, array $ahora, Get $get, Set $set): void
    {
        if (($get('armado') ?: null) === Armado::proponer(...$antes)) {
            $set('armado', Armado::proponer(...$ahora));
        }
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

    /** Con factor 0 no se suma flete, así que no hace falta el volumen. */
    private static function sinFlete(Get $get): bool
    {
        return is_numeric($get('factor_flete')) && (float) $get('factor_flete') === 0.0;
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
            'pvp' => $numero('pvp'),
            'contenido' => $numero('contenido'),
            'peso_kg' => $numero('peso_kg'),
        ]);
    }

    private static function resumen(Sku $sku): string
    {
        [$conIva, $sinIva] = [$sku->precioConIva(), $sku->precioSinIva()];

        return 'PVP: '.SkusTable::total($conIva).' con IVA = '.SkusTable::total($sinIva).' + '.SkusTable::total(round($conIva, 2) - round($sinIva, 2)).' de IVA';
    }

    /** De dónde sale el precio de un SKU a granel. */
    private static function detalle(Sku $sku): ?string
    {
        return $sku->precio_por === PrecioPor::Unidad
            ? null
            : SkusTable::dinero((float) $sku->pvp).' × '.SkusTable::numero((float) $sku->contenido)." {$sku->precio_por->abreviatura()}.";
    }

    private static function codigoRepetido(?string $codigo, ?Sku $record): ?string
    {
        $otro = self::duenioDelCodigo($codigo, $record);

        return $otro === null ? null : "El código {$otro->codigo} ya es de \"{$otro->nombre}\" ({$otro->estado->value}). Use otro o edite ese SKU.";
    }

    /**
     * Lo que puede distinguir a dos SKU con el mismo nombre. Se usa en el aviso del formulario y en la revisión de la carga.
     *
     * @return array<Component>
     */
    public static function camposDelDiferencial(): array
    {
        return [
            TextInput::make('nombre')
                ->label('Nombre')
                ->required()
                ->maxLength(255),
            CampoCatalogo::make('presentacion')
                ->label('Presentación')
                ->helperText('Tamaño, empaque, sellado o dispensador: 20Kg. Sellado, Caja x 12...'),
            TextInput::make('peso_kg')
                ->label('Volumen para el flete')
                ->numeric()
                ->minValue(0)
                ->maxValue(9999999.999),
            CampoCatalogo::make('marca')
                ->label('Marca'),
            CampoCaracteristicas::make('caracteristicas'),
        ];
    }

    /** @return array<string, mixed> */
    private static function datosDelDiferencial(Get $get): array
    {
        return Diferencial::datos(
            $get('presentacion'),
            is_numeric($get('peso_kg')) ? (float) $get('peso_kg') : null,
            self::enum(PrecioPor::class, $get('precio_por')),
            $get('marca'),
            $get('caracteristicas'),
            $get('armado'),
        );
    }

    /** Otro SKU que se llama igual y no se distingue en nada. Al editar, uno que ya estaba así se deja guardar. */
    private static function identico(Get $get, ?Sku $record): ?Sku
    {
        $datos = self::datosDelDiferencial($get);

        if ($record !== null && Catalogo::slug((string) $get('nombre')) === Catalogo::slug($record->nombre) && $datos === Diferencial::deSku($record)) {
            return null;
        }

        return Sku::conNombre($get('nombre'), $record)->first(fn (Sku $otro): bool => Diferencial::entre($datos, Diferencial::deSku($otro)) === []);
    }

    private static function nombreSinDiferencial(Get $get, ?Sku $record): ?string
    {
        $otro = self::identico($get, $record);

        return $otro === null ? null : "El nombre \"{$otro->nombre}\" ya es de {$otro->codigo} (".implode(', ', array_filter([$otro->datosPresentacion?->nombre, $otro->estado->value])).') y nada los distingue. Agregue un diferencial: '.Diferencial::LISTA.'.';
    }

    /** Con qué SKU comparte el nombre y qué los distingue. */
    private static function diferencias(Get $get, ?Sku $record): ?string
    {
        $otros = Sku::conNombre($get('nombre'), $record);
        $datos = self::datosDelDiferencial($get);

        $frases = $otros->take(3)
            ->map(fn (Sku $otro): array => [$otro->codigo, Diferencial::entre($datos, Diferencial::deSku($otro))])
            ->reject(fn (array $par): bool => $par[1] === [])
            ->map(fn (array $par): string => "Se distingue de {$par[0]} por: ".implode(', ', $par[1]).'.');

        return $frases->isEmpty() ? null : $frases->implode(' ').($otros->count() > 3 ? ' Y hay '.($otros->count() - 3).' más con este nombre.' : '');
    }

    private static function cambiarCodigo(string $codigo, Set $set, HasSchemas $livewire): void
    {
        $set('codigo', Sku::normalizarCodigo($codigo));
        $livewire->resetErrorBag('data.codigo');
    }

    /** El otro SKU que ya tiene ese código. */
    private static function duenioDelCodigo(?string $codigo, ?Sku $record): ?Sku
    {
        $codigo = Sku::normalizarCodigo($codigo);

        return $codigo === null ? null : Sku::query()
            ->where('codigo', $codigo)
            ->when($record, fn (Builder $query, Sku $record): Builder => $query->whereKeyNot($record->getKey()))
            ->first();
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
