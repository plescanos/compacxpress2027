<?php

namespace App\Filament\Resources\ListasProductos\Pages;

use App\Filament\Forms\Aviso;
use App\Filament\Resources\ListasProductos\ListaProductoResource;
use App\Models\ListaProducto;
use App\Models\User;
use App\Support\CargaListaProductos;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use RuntimeException;

/**
 * Arma una lista de productos desde un archivo, en dos pasos: "Revisar" muestra qué pasaría sin guardar y solo
 * entonces aparece el botón para guardar. Cambiar cualquier dato obliga a revisar otra vez.
 *
 * @property-read Schema $form
 */
class CargarListaProductos extends Page
{
    /** Filas que se muestran de cada tabla de la revisión. */
    private const MAXIMO_FILAS = 500;

    protected static string $resource = ListaProductoResource::class;

    protected static ?string $title = 'Cargar lista de productos';

    protected static ?string $breadcrumb = 'Cargar';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    /** @var array<string, mixed>|null resumen de la última revisión */
    #[Locked]
    public ?array $resultado = null;

    /** Lo que se revisó (archivo, lista y cliente): solo eso se puede guardar. */
    #[Locked]
    public ?string $revisado = null;

    public static function canAccess(array $parameters = []): bool
    {
        return parent::canAccess($parameters) && auth()->user()->can('create', ListaProducto::class);
    }

    public function mount(): void
    {
        $this->form->fill();
    }

    public function getSubheading(): string
    {
        return 'Arme una lista con los productos de un archivo. Primero verá una revisión: nada se guarda hasta que usted lo confirme.';
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('1. Elija la lista y el archivo')
                    ->columns(2)
                    ->schema([
                        Select::make('lista_id')
                            ->label('Lista')
                            ->options(fn (): array => ListaProducto::query()->orderBy('nombre')->pluck('nombre', 'id')->all())
                            ->placeholder('Crear una lista nueva')
                            ->live()
                            ->afterStateUpdated(fn () => $this->olvidarRevision())
                            ->helperText('Si elige una que ya existe, se le agregan los productos del archivo y conserva los que tiene.'),
                        TextInput::make('nombre')
                            ->label('Nombre de la lista nueva')
                            ->required()
                            ->maxLength(100)
                            ->unique(ListaProducto::class, 'nombre')
                            ->placeholder('Lista de productos 1')
                            ->visible(fn (Get $get): bool => blank($get('lista_id'))),
                        FileUpload::make('archivo')
                            ->label('Archivo .xlsx, .csv o .sql')
                            ->maxSize(20480)
                            ->storeFiles(false)
                            ->previewable(false)
                            ->required()
                            ->live()
                            ->columnSpanFull()
                            ->afterStateUpdated(fn () => $this->olvidarRevision())
                            ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                                if ($value instanceof TemporaryUploadedFile && ! in_array(Str::lower($value->getClientOriginalExtension()), CargaListaProductos::EXTENSIONES, true)) {
                                    $fail("\"{$value->getClientOriginalName()}\" no es .xlsx, .csv ni .sql. Si es un .xls, ábralo en Excel y guárdelo como .xlsx.");
                                }
                            })
                            ->helperText(fn (): string => 'Una fila por producto, con una columna "codigo" y, si quiere, "factor_flete".'.(User::veAvisosDeIt() ? ' También sirve la tabla precios_por_cliente del extranet antiguo: se usan id_p y activo; el factor y los precios se ignoran, porque aquí se calculan.' : '')),
                        TextInput::make('cliente')
                            ->label('Cliente en el extranet antiguo (id_c)')
                            ->integer()
                            ->minValue(1)
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn () => $this->olvidarRevision())
                            ->visible(fn (): bool => User::veAvisosDeIt())
                            ->helperText('Solo hace falta si el archivo trae productos de varios clientes.'),
                    ]),
                Section::make('2. Revise antes de guardar')
                    ->key('revision')
                    ->visible(fn (): bool => $this->resultado !== null)
                    ->schema([
                        Aviso::make(fn (): string => 'Todavía no se guarda nada. Se agregarán '.($this->resultado['porAgregar'] ?? 0).' productos')
                            ->key('avisoRevision')
                            ->description('Si está de acuerdo, presione el botón de abajo. Los productos sin factor de flete en el archivo usan el de su SKU; después puede cambiarlo en la lista.')
                            ->visible(fn (): bool => $this->hayPorAgregar()),
                        Aviso::make('No hay productos que agregar')
                            ->key('avisoNada')
                            ->description('Revise el detalle de abajo.')
                            ->visible(fn (): bool => ! $this->hayPorAgregar()),
                        View::make('filament.listas-productos.revision')
                            ->viewData(fn (): array => ['resultado' => $this->resultado]),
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
                        Action::make('guardar')
                            ->label(fn (): string => (blank($this->data['lista_id'] ?? null) ? 'Crear la lista con ' : 'Agregar ').($this->resultado['porAgregar'] ?? 0).' productos')
                            ->visible(fn (): bool => $this->hayPorAgregar())
                            ->action('guardar'),
                        Action::make('revisar')
                            ->label('Revisar archivo')
                            ->submit('form')
                            ->visible(fn (): bool => $this->resultado === null),
                        Action::make('back')
                            ->label('Regresar')
                            ->color('gray')
                            ->url(ListaProductoResource::getUrl()),
                    ]),
                ]),
        ]);
    }

    public function revisar(): void
    {
        $this->olvidarRevision();
        $datos = $this->form->getState();

        if (($carga = $this->leer($datos)) !== null) {
            $this->resultado = self::resumir($carga);
            $this->revisado = self::huella($datos);
        }
    }

    public function guardar(): void
    {
        $datos = $this->form->getState();

        if ($this->revisado === null || self::huella($datos) !== $this->revisado) {
            $this->olvidarRevision();
            Notification::make()->warning()->title('Revise el archivo antes de guardar')->send();

            return;
        }

        // Se vuelve a leer: entre la revisión y ahora pudieron cambiar los SKU o la lista.
        if (($carga = $this->leer($datos)) === null) {
            return;
        }

        $lista = self::lista($datos) ?? new ListaProducto(['nombre' => $datos['nombre']]);
        $carga->guardar($lista);

        Notification::make()->success()->title("Lista \"{$lista->nombre}\" guardada")
            ->body('Se agregaron '.count($carga->porAgregar).' productos. Ahora puede asignarla en la pestaña Clientes.')
            ->send();
        $this->redirect(ListaProductoResource::getUrl('edit', ['record' => $lista]));
    }

    /** @param  array<string, mixed>  $datos */
    private function leer(array $datos): ?CargaListaProductos
    {
        abort_unless(static::canAccess(), 403);
        set_time_limit(300);

        try {
            return CargaListaProductos::revisar($datos['archivo']->getRealPath(), self::lista($datos), filled($datos['cliente'] ?? null) ? (int) $datos['cliente'] : null);
        } catch (RuntimeException $error) {
            // Los errores de la base también son RuntimeException, pero su texto no ayuda a la persona.
            if ($error::class !== RuntimeException::class) {
                throw $error;
            }

            $this->addError('data.archivo', $error->getMessage());

            return null;
        }
    }

    /** @param  array<string, mixed>  $datos */
    private static function lista(array $datos): ?ListaProducto
    {
        return filled($datos['lista_id'] ?? null) ? ListaProducto::query()->findOrFail($datos['lista_id']) : null;
    }

    private function olvidarRevision(): void
    {
        $this->resultado = null;
        $this->revisado = null;
    }

    private function hayPorAgregar(): bool
    {
        return ($this->resultado['porAgregar'] ?? 0) > 0;
    }

    /** @param  array<string, mixed>  $datos */
    private static function huella(array $datos): string
    {
        return implode('|', [$datos['archivo']->getFilename(), $datos['lista_id'] ?? '', $datos['cliente'] ?? '']);
    }

    /** @return array<string, mixed> */
    private static function resumir(CargaListaProductos $carga): array
    {
        $tabla = fn (array $filas): array => ['total' => count($filas), 'filas' => array_slice($filas, 0, self::MAXIMO_FILAS)];

        return [
            'porAgregar' => count($carga->porAgregar),
            'yaEstaban' => $carga->yaEstaban,
            'usaIdAntiguo' => $carga->usaIdAntiguo,
            'conFactor' => $tabla($carga->conFactor),
            'noEncontrados' => $tabla($carga->noEncontrados),
            'desactivados' => $tabla($carga->desactivados),
            'skusInactivos' => $tabla($carga->skusInactivos),
        ];
    }
}
