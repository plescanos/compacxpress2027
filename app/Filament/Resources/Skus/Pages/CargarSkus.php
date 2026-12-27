<?php

namespace App\Filament\Resources\Skus\Pages;

use App\Filament\Forms\Aviso;
use App\Filament\Resources\Skus\SkuResource;
use App\Models\Sku;
use App\Models\User;
use App\Support\CargaSkus;
use App\Support\ImportadorSkus;
use App\Support\LectorTabla;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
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
                            ->maxFiles(count(CargaSkus::TABLAS) + 1)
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
                    ->visible(fn (): bool => $this->resultado !== null)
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

    public function revisar(): void
    {
        $this->olvidarRevision();
        $archivos = $this->form->getState()['archivos'];

        if (($importador = $this->ejecutar($archivos, prueba: true)) !== null) {
            $this->resultado = $this->resumir($importador);
            $this->revisados = self::huella($archivos);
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
            $rutas = [];

            foreach ($archivos as $archivo) {
                if (isset($rutas[$archivo->getClientOriginalName()])) {
                    throw new RuntimeException("Subió dos veces \"{$archivo->getClientOriginalName()}\". Deje solo uno.");
                }

                $rutas[$archivo->getClientOriginalName()] = $archivo->getRealPath();
            }

            return CargaSkus::ejecutar(CargaSkus::reconocer($rutas), $prueba);
        } catch (RuntimeException $error) {
            // Los errores de la base también son RuntimeException, pero su texto no ayuda a la persona.
            if ($error::class !== RuntimeException::class) {
                throw $error;
            }

            $this->addError('data.archivos', $error->getMessage());

            return null;
        }
    }

    private function olvidarRevision(): void
    {
        $this->resultado = null;
        $this->revisados = null;
        $this->cargado = false;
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

        return [
            'totales' => $importador->totales,
            'etiquetadas' => $esIt ? $importador->etiquetadas : [],
            'tablasQueFaltan' => $importador->tablasQueFaltan,
            ...collect(['errores', 'avisos', 'cambiosDePrecio', ...($esIt ? ['volumenesPorRevisar'] : [])])->mapWithKeys(fn (string $lista): array => [$lista => [
                'total' => count($importador->{$lista}),
                'filas' => array_slice($importador->{$lista}, 0, self::MAXIMO_FILAS),
            ]])->all(),
        ];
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
