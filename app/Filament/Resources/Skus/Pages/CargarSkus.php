<?php

namespace App\Filament\Resources\Skus\Pages;

use App\Filament\Forms\Aviso;
use App\Filament\Resources\Skus\Pages\Concerns\DecideTextos;
use App\Filament\Resources\Skus\Schemas\SkuForm;
use App\Filament\Resources\Skus\SkuResource;
use App\Models\Sku;
use App\Models\User;
use App\Support\Caracteristicas;
use App\Support\CargaSkus;
use App\Support\Diferencial;
use App\Support\ImportadorSkus;
use App\Support\LectorTabla;
use App\Support\ObservacionesSkus;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Size;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Crea y actualiza SKU en bloque desde Excel o CSV, en dos pasos: "Revisar" muestra qué pasaría sin guardar
 * y solo entonces aparece "Cargar". Cambiar los archivos obliga a revisar otra vez.
 *
 * @property-read Schema $form
 */
class CargarSkus extends Page
{
    use DecideTextos;

    /** Filas que se muestran de cada lista, para que un archivo con muchos errores no bloquee la pantalla. */
    private const MAXIMO_FILAS = 100;

    protected static string $resource = SkuResource::class;

    protected static ?string $title = 'Cargar SKU';

    protected static ?string $breadcrumb = 'Cargar';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    /** @var array<string, mixed>|null resumen de la última revisión o carga */
    #[Locked]
    public ?array $resultado = null;

    /** Archivos que se revisaron: solo esos se pueden cargar. */
    #[Locked]
    public ?string $revisados = null;

    #[Locked]
    public bool $cargado = false;

    /** @var array<int, array<string, string>> fila => lo que se escribió en la revisión, en lugar de lo que trae el archivo */
    #[Locked]
    public array $correcciones = [];

    public static function canAccess(array $parameters = []): bool
    {
        return parent::canAccess($parameters) && auth()->user()->can('cargar', Sku::class);
    }

    public function mount(): void
    {
        $this->form->fill();
    }

    public function getSubheading(): string
    {
        return 'Cree o actualice muchos SKU a la vez desde Excel o CSV. Primero verá una revisión: nada se guarda hasta que usted lo confirme.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('plantilla')
                ->label('Descargar plantilla')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->action(fn (): BinaryFileResponse => $this->descargarPlantilla()),
        ];
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('1. Elija los archivos')
                    ->description(fn (): string => User::veAvisosDeIt() ? 'Puede usar la plantilla (botón de arriba) o las tablas del extranet antiguo.' : 'Use la plantilla: descárguela con el botón de arriba y llene una fila por SKU.')
                    ->schema([
                        FileUpload::make('archivos')
                            ->label('Archivos .xlsx o .csv')
                            ->multiple()
                            ->maxFiles(fn (): int => count(CargaSkus::TABLAS) + (User::veAvisosDeIt() ? 2 : 1))
                            ->maxSize(10240)
                            ->storeFiles(false)
                            ->previewable(false)
                            ->required()
                            ->live()
                            ->afterStateUpdated(fn () => $this->olvidarRevision())
                            ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                                if ($value instanceof TemporaryUploadedFile && ! in_array(Str::lower($value->getClientOriginalExtension()), LectorTabla::EXTENSIONES, true)) {
                                    $fail("\"{$value->getClientOriginalName()}\" no es .xlsx ni .csv. Si es un .xls, ábralo en Excel y guárdelo como .xlsx.");
                                }
                            })
                            ->helperText(fn (): ?string => User::veAvisosDeIt() ? 'Del extranet antiguo, suba juntas: productos, '.implode(', ', array_keys(CargaSkus::TABLAS)).'. Con ellas se convierten los números (categoria_id 5) en palabras (Cocina).' : null),
                    ]),
                Section::make(fn (): string => $this->cargado ? '2. Resultado de la carga' : '2. Revise antes de guardar')
                    ->key('revision')
                    ->visible(fn (): bool => $this->resultado !== null)
                    ->headerActions([
                        Action::make('descargarObservaciones')
                            ->label('Descargar observaciones en Excel')
                            ->tooltip('Solo lo ve IT. Trae los repetidos, los errores y las observaciones para corregirlos y volver a subirlos con los mismos archivos.')
                            ->icon(Heroicon::OutlinedArrowDownTray)
                            ->color('gray')
                            ->visible(fn (): bool => User::veAvisosDeIt())
                            ->action(fn (): ?BinaryFileResponse => $this->descargarObservaciones()),
                    ])
                    ->schema([
                        Aviso::make(fn (): string => 'Todavía no se guarda nada. '.$this->porCargar())
                            ->key('avisoRevision')
                            ->description('Si está de acuerdo, presione "Cargar" abajo. Lo que trae el archivo reemplaza lo que hoy tienen esos SKU; las celdas vacías no cambian nada y los SKU que no están en el archivo se quedan como están.')
                            ->visible(fn (): bool => ! $this->cargado && $this->hayPorCargar()),
                        Aviso::make('No hay nada que guardar')
                            ->key('avisoNada')
                            ->description(fn (): string => ($this->resultado['totales']['con_error'] ?? 0) > 0
                                ? 'Corrija en su archivo las filas de abajo y vuelva a subirlo.'
                                : 'Los SKU ya tienen los mismos datos que el archivo.')
                            ->visible(fn (): bool => ! $this->cargado && ! $this->hayPorCargar()),
                        View::make('filament.skus.revision')
                            ->viewData(fn (): array => ['resultado' => $this->resultado, 'cargado' => $this->cargado]),
                    ]),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('revisar')
                ->footer([
                    Actions::make([
                        Action::make('cargar')
                            ->label(fn (): string => 'Cargar '.$this->cantidad())
                            ->visible(fn (): bool => ! $this->cargado && $this->hayPorCargar())
                            ->action('cargar'),
                        Action::make('revisar')
                            ->label('Revisar archivos')
                            ->submit('form')
                            ->visible(fn (): bool => $this->resultado === null),
                        Action::make('verSkus')
                            ->label('Ver los SKU')
                            ->url(SkuResource::getUrl())
                            ->visible(fn (): bool => $this->cargado),
                        Action::make('back')
                            ->label('Regresar')
                            ->color('gray')
                            ->url(SkuResource::getUrl())
                            ->visible(fn (): bool => ! $this->cargado),
                    ]),
                ]),
        ]);
    }

    /** Cambia el código de una fila sin tocar el archivo y repite la revisión. */
    public function corregirCodigoAction(): Action
    {
        return Action::make('corregirCodigo')
            ->label('Cambiar código')
            ->button()
            ->size(Size::Small)
            ->modalHeading(fn (array $arguments): string => 'Cambiar el código de la fila '.($arguments['fila'] ?? ''))
            ->modalDescription('Se usará en esta carga. Corríjalo también en su archivo si lo va a volver a subir.')
            ->modalSubmitActionLabel('Usar este código')
            ->fillForm(fn (array $arguments): array => ['codigo' => $this->sugerencia($arguments['fila'] ?? null)])
            ->schema([
                TextInput::make('codigo')
                    ->label('Código nuevo')
                    ->required()
                    ->maxLength(45)
                    ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                        $otro = Sku::query()->where('codigo', Sku::normalizarCodigo($value))->first();

                        if ($otro !== null) {
                            $fail("El código {$otro->codigo} ya es de \"{$otro->nombre}\". Use otro.");
                        }
                    })
                    ->helperText('Le proponemos el siguiente libre. Puede escribir otro.'),
            ])
            ->action(function (array $arguments, array $data): void {
                if ($this->cargado || $this->sugerencia($arguments['fila'] ?? null) === null) {
                    return;
                }

                $this->correcciones[(int) $arguments['fila']]['codigo'] = (string) Sku::normalizarCodigo($data['codigo']);
                $this->repetirRevision();
            });
    }

    /** Agrega a una fila lo que la distingue de otro SKU con el mismo nombre, sin tocar el archivo, y repite la revisión. */
    public function agregarDiferencialAction(): Action
    {
        return Action::make('agregarDiferencial')
            ->label('Agregar diferencial')
            ->button()
            ->size(Size::Small)
            ->modalHeading(fn (array $arguments): string => 'Agregar un diferencial a la fila '.($arguments['fila'] ?? ''))
            ->modalDescription('Cambie al menos un dato. Se usará en esta carga; corríjalo también en su archivo si lo va a volver a subir.')
            ->modalSubmitActionLabel('Usar estos datos')
            ->fillForm(fn (array $arguments): array => $this->sinDiferencial($arguments['fila'] ?? null) ?? [])
            ->schema(SkuForm::camposDelDiferencial())
            ->action(function (array $arguments, array $data): void {
                $fila = (int) ($arguments['fila'] ?? 0);

                $anterior = $this->sinDiferencial($fila);

                if ($this->cargado || $anterior === null) {
                    return;
                }
                $data['caracteristicas'] = Caracteristicas::texto($data['caracteristicas'] ?? []);
                $anterior['caracteristicas'] = Caracteristicas::texto($anterior['caracteristicas']);
                // Solo lo que cambió: así, con otra presentación, el volumen se vuelve a calcular.
                $data = array_filter($data, fn (mixed $valor, string $campo): bool => is_numeric($valor) && is_numeric($anterior[$campo]) ? (float) $valor !== (float) $anterior[$campo] : $valor !== $anterior[$campo], ARRAY_FILTER_USE_BOTH);

                $this->correcciones[$fila] = [...$this->correcciones[$fila] ?? [], ...array_map(strval(...), array_filter($data, filled(...)))];
                $this->repetirRevision();

                if ($this->sinDiferencial($fila) !== null) {
                    Notification::make()->danger()->title("La fila {$fila} sigue igual a otro SKU")->body('Cambie el nombre o agregue un diferencial: '.Diferencial::LISTA.'.')->send();
                }
            });
    }

    protected function textosPorDecidir(): array
    {
        return $this->cargado ? [] : $this->resultado['textos'] ?? [];
    }

    protected function alDecidirTexto(): void
    {
        $this->repetirRevision();
    }

    /** @return array<string, mixed>|null */
    private function sinDiferencial(mixed $fila): ?array
    {
        return $this->resultado['sinDiferencial'][(int) $fila] ?? null;
    }

    /** Código libre para una fila de la revisión; null si esa fila no se puede corregir. */
    private function sugerencia(mixed $fila): ?string
    {
        return $this->resultado['sugerencias'][(int) $fila] ?? null;
    }

    public function revisar(): void
    {
        $this->olvidarRevision();
        $this->repetirRevision();
    }

    private function repetirRevision(): void
    {
        $archivos = $this->form->getState()['archivos'];

        if (($importador = $this->ejecutar($archivos, prueba: true)) !== null) {
            $this->resultado = $this->resumir($importador);
            $this->revisados = self::huella($archivos);

            if ($importador->corregidasEnExcel !== null) {
                Notification::make()->info()->title($importador->corregidasEnExcel === 0
                    ? 'El Excel de observaciones no trae cambios'
                    : "Se usarán los cambios de {$importador->corregidasEnExcel} filas del Excel de observaciones")->send();
            }
        }
    }

    public function cargar(): void
    {
        $archivos = $this->form->getState()['archivos'];

        if ($this->cargado || $this->revisados === null || self::huella($archivos) !== $this->revisados) {
            $this->olvidarRevision();
            Notification::make()->warning()->title('Revise los archivos antes de cargarlos')->send();

            return;
        }

        if (($importador = $this->ejecutar($archivos, prueba: false)) === null) {
            return;
        }

        $this->resultado = $this->resumir($importador);
        $this->cargado = true;
        Notification::make()->success()->title('SKU cargados')
            ->body("{$importador->totales['nuevos']} nuevos y {$importador->totales['actualizados']} actualizados.")
            ->send();
    }

    /** @param  array<TemporaryUploadedFile>  $archivos */
    private function ejecutar(array $archivos, bool $prueba): ?ImportadorSkus
    {
        abort_unless(static::canAccess(), 403);
        set_time_limit(300);

        try {
            return CargaSkus::ejecutar($this->tablas($archivos), $prueba, correcciones: $this->correcciones);
        } catch (RuntimeException $error) {
            $this->mostrarError($error);

            return null;
        }
    }

    /** Los errores de la base también son RuntimeException, pero su texto no ayuda a la persona. */
    private function mostrarError(RuntimeException $error): void
    {
        if ($error::class !== RuntimeException::class) {
            throw $error;
        }

        $this->addError('data.archivos', $error->getMessage());
    }

    /**
     * @param  array<TemporaryUploadedFile>  $archivos
     * @return array<string, string> tabla => ruta
     */
    private function tablas(array $archivos): array
    {
        $rutas = [];

        foreach ($archivos as $archivo) {
            if (isset($rutas[$archivo->getClientOriginalName()])) {
                throw new RuntimeException("Subió dos veces \"{$archivo->getClientOriginalName()}\". Deje solo uno.");
            }

            $rutas[$archivo->getClientOriginalName()] = $archivo->getRealPath();
        }

        $tablas = CargaSkus::reconocer($rutas);

        if (isset($tablas[ObservacionesSkus::TABLA]) && ! User::veAvisosDeIt()) {
            throw new RuntimeException('El Excel de observaciones solo lo puede subir IT.');
        }

        return $tablas;
    }

    private function descargarObservaciones(): ?BinaryFileResponse
    {
        set_time_limit(300);
        $ruta = tempnam(sys_get_temp_dir(), 'observaciones');

        try {
            // Si ya se subió uno corregido, los nuevos salen del archivo original y con esos cambios puestos.
            $tablas = $this->tablas($this->form->getState()['archivos']);
            $escritas = isset($tablas[ObservacionesSkus::TABLA]) ? ObservacionesSkus::correcciones($tablas[ObservacionesSkus::TABLA], $tablas[CargaSkus::PRODUCTOS]) : [];
            unset($tablas[ObservacionesSkus::TABLA]);
            $cantidad = ObservacionesSkus::descargar($ruta, $tablas, array_replace_recursive($escritas, $this->correcciones));
        } catch (RuntimeException $error) {
            $this->mostrarError($error);

            return null;
        }

        if ($cantidad === 0) {
            Notification::make()->success()->title('No hay nada que revisar')->send();

            return null;
        }

        if (($faltan = array_keys($this->resultado['tablasQueFaltan'] ?? [])) !== []) {
            Notification::make()->warning()->persistent()->title('Antes de entregar el Excel, suba las tablas que faltan')
                ->body('Sin '.implode(', ', $faltan).', al Excel le faltan datos que sí están en su extranet antiguo. Súbalas, revise y descárguelo otra vez.')->send();
        }

        return response()->download($ruta, 'sku-observaciones.xlsx')->deleteFileAfterSend();
    }

    private function olvidarRevision(): void
    {
        $this->resultado = null;
        $this->revisados = null;
        $this->cargado = false;
        $this->correcciones = [];
    }

    /** @param  array<TemporaryUploadedFile>  $archivos */
    private static function huella(array $archivos): string
    {
        return collect($archivos)->map(fn (TemporaryUploadedFile $archivo): string => $archivo->getFilename())->sort()->implode('|');
    }

    /**
     * Llega al navegador, así que lo que es solo para IT no se incluye para los demás.
     *
     * @return array<string, mixed>
     */
    private function resumir(ImportadorSkus $importador): array
    {
        $esIt = User::veAvisosDeIt();
        $porCorregir = [...array_column($importador->codigosPorCorregir, 0), ...array_column($importador->nombresRepetidos, 0)];
        $listas = [
            'codigosPorCorregir' => $importador->codigosPorCorregir,
            'errores' => array_values(array_filter($importador->errores, fn (array $error): bool => ! in_array($error[0], $porCorregir, true))),
            'cambiosDeNombre' => $importador->cambiosDeNombre,
            'nombresRepetidos' => $importador->nombresRepetidos,
            'cambiosDePrecio' => $importador->cambiosDePrecio,
            'avisos' => $importador->avisos,
            ...($esIt ? ['volumenesPorRevisar' => $importador->volumenesPorRevisar, 'fletesPorRevisar' => $importador->fletesPorRevisar] : []),
        ];
        $listas = array_map(fn (array $filas): array => ['total' => count($filas), 'filas' => array_slice($filas, 0, self::MAXIMO_FILAS)], $listas);

        return [
            'totales' => $importador->totales,
            'textos' => $importador->textos->encontrados(),
            'etiquetadas' => $esIt ? $importador->etiquetadas : [],
            'tablasQueFaltan' => $importador->tablasQueFaltan,
            'enlaces' => array_map(fn (int $id): string => SkuResource::getUrl('edit', ['record' => $id]), auth()->user()->can('create', Sku::class) ? $importador->existentes : []),
            'sinDiferencial' => array_intersect_key($importador->sinDiferencial, array_flip(array_column($listas['nombresRepetidos']['filas'], 0))),
            'sugerencias' => self::sugerencias($importador, [...$listas['codigosPorCorregir']['filas'], ...$listas['cambiosDeNombre']['filas']]),
            ...$listas,
        ];
    }

    /**
     * Un código libre para cada fila que se puede corregir, sin proponer el mismo a dos.
     *
     * @param  list<array<int, mixed>>  $filas
     * @return array<int, string>
     */
    private static function sugerencias(ImportadorSkus $importador, array $filas): array
    {
        $ocupados = $importador->codigos();
        $sugerencias = [];

        foreach ($filas as [$fila, $codigo]) {
            // Sin código en el archivo, o con uno muy largo, no hay de dónde proponer: se escribe a mano.
            $sugerencias[$fila] = $codigo === '—' || mb_strlen($codigo) > 42 ? '' : Sku::siguienteCodigo($codigo, $ocupados);
            $ocupados[] = $sugerencias[$fila];
        }

        return $sugerencias;
    }

    private function hayPorCargar(): bool
    {
        return $this->resultado !== null && $this->resultado['totales']['nuevos'] + $this->resultado['totales']['actualizados'] > 0;
    }

    private function cantidad(): string
    {
        return (($this->resultado['totales']['nuevos'] ?? 0) + ($this->resultado['totales']['actualizados'] ?? 0)).' SKU';
    }

    private function porCargar(): string
    {
        $totales = $this->resultado['totales'] ?? ['nuevos' => 0, 'actualizados' => 0];

        return "Se crearán {$totales['nuevos']} y se actualizarán {$totales['actualizados']}.";
    }

    private function descargarPlantilla(): BinaryFileResponse
    {
        $ruta = tempnam(sys_get_temp_dir(), 'plantilla');
        CargaSkus::plantilla($ruta);

        return response()->download($ruta, 'plantilla-skus.xlsx')->deleteFileAfterSend();
    }
}
