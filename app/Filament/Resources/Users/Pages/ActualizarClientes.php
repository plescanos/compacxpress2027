<?php

namespace App\Filament\Resources\Users\Pages;

use App\Enums\AccionClientes;
use App\Filament\Forms\Aviso;
use App\Filament\Resources\Users\Actions\RespaldarClientesAction;
use App\Filament\Resources\Users\UserResource;
use App\Models\RegistroClientes;
use App\Models\User;
use App\Support\ActualizacionClientes;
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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use RuntimeException;

/**
 * Actualiza clientes desde Excel o CSV en dos pasos, como CargarSkus: "Revisar" muestra qué cambiaría sin guardar
 * y solo entonces aparece "Actualizar". Cambiar el archivo obliga a revisar otra vez.
 *
 * @property-read Schema $form
 */
class ActualizarClientes extends Page
{
    /** Filas que se muestran de cada lista, para que un archivo grande no bloquee la pantalla. */
    private const MAXIMO_FILAS = 200;

    protected static string $resource = UserResource::class;

    protected static ?string $title = 'Actualizar base de datos de clientes';

    protected static ?string $breadcrumb = 'Actualizar clientes';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    /** @var array<string, mixed>|null resumen de la última revisión o actualización */
    #[Locked]
    public ?array $resultado = null;

    /** Archivo que se revisó: solo ese se puede guardar. */
    #[Locked]
    public ?string $revisado = null;

    #[Locked]
    public bool $guardado = false;

    public static function canAccess(array $parameters = []): bool
    {
        return parent::canAccess($parameters) && auth()->user()->can('actualizarClientes', User::class);
    }

    public function mount(): void
    {
        $this->form->fill();
    }

    public function getSubheading(): string
    {
        return 'Cambie muchos clientes a la vez desde Excel o CSV. Primero verá una revisión: nada se guarda hasta que usted lo confirme.';
    }

    protected function getHeaderActions(): array
    {
        return [RespaldarClientesAction::make()];
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('1. Elija el archivo')
                    ->description('Descargue un respaldo, cambie lo que necesite y súbalo aquí. Puede dejar solo las filas de los clientes que cambió. No modifique la columna id_cliente ni los nombres de las columnas.')
                    ->schema([
                        FileUpload::make('archivo')
                            ->label('Archivo .xlsx o .csv')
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
                            ->helperText('Aquí no se crean clientes ni se cambian contraseñas. Una celda vacía no borra nada: para borrar un dato, edite al cliente.'),
                    ]),
                Section::make(fn (): string => $this->guardado ? '2. Resultado' : '2. Revise antes de guardar')
                    ->key('revision')
                    ->visible(fn (): bool => $this->resultado !== null)
                    ->schema([
                        Aviso::make(fn (): string => "Todavía no se guarda nada. Por actualizar: {$this->cantidad()}.")
                            ->key('avisoRevision')
                            ->description('Mire abajo cada cambio: qué dice hoy y qué dirá. Si el archivo es de hace días, compruebe que no regrese un dato que alguien ya corrigió. Si está de acuerdo, presione "Actualizar".')
                            ->visible(fn (): bool => ! $this->guardado && $this->hayPorGuardar()),
                        Aviso::make('No hay nada que guardar')
                            ->key('avisoNada')
                            ->description(fn (): string => ($this->resultado['totales']['con_error'] ?? 0) > 0
                                ? 'Corrija en su archivo las filas de abajo y vuelva a subirlo.'
                                : 'Los clientes ya tienen los mismos datos que el archivo.')
                            ->visible(fn (): bool => ! $this->guardado && ! $this->hayPorGuardar()),
                        View::make('filament.clientes.revision')
                            ->viewData(fn (): array => ['resultado' => $this->resultado, 'guardado' => $this->guardado]),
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
                        Action::make('actualizar')
                            ->label(fn (): string => "Actualizar {$this->cantidad()}")
                            ->visible(fn (): bool => ! $this->guardado && $this->hayPorGuardar())
                            ->action('actualizar'),
                        Action::make('revisar')
                            ->label('Revisar archivo')
                            ->submit('form')
                            ->visible(fn (): bool => $this->resultado === null),
                        Action::make('back')
                            ->label('Regresar')
                            ->color('gray')
                            ->url(UserResource::getUrl()),
                    ]),
                ]),
        ]);
    }

    public function revisar(): void
    {
        $this->olvidarRevision();
        $archivo = $this->archivo();

        if (($actualizacion = $this->ejecutar($archivo, prueba: true)) !== null) {
            $this->resultado = self::resumir($actualizacion);
            $this->revisado = $archivo->getFilename();
        }
    }

    public function actualizar(): void
    {
        $archivo = $this->archivo();

        if ($this->guardado || $this->revisado === null || $archivo->getFilename() !== $this->revisado) {
            $this->olvidarRevision();
            Notification::make()->warning()->title('Revise el archivo antes de actualizar')->send();

            return;
        }

        // El registro y los cambios se guardan juntos: no puede quedar uno sin el otro.
        $actualizacion = DB::transaction(function () use ($archivo): ?ActualizacionClientes {
            $actualizacion = $this->ejecutar($archivo, prueba: false);

            if (($actualizacion?->totales['actualizados'] ?? 0) > 0) {
                RegistroClientes::anotar(auth()->user(), AccionClientes::Actualizacion, $archivo->getClientOriginalName(), $actualizacion->totales['actualizados']);
            }

            return $actualizacion;
        });

        if ($actualizacion === null) {
            return;
        }

        $this->resultado = self::resumir($actualizacion);
        $this->guardado = true;
        Notification::make()->success()->title("Base de datos actualizada: {$this->cantidad()}")->send();
    }

    private function archivo(): TemporaryUploadedFile
    {
        return $this->form->getState()['archivo'];
    }

    private function ejecutar(TemporaryUploadedFile $archivo, bool $prueba): ?ActualizacionClientes
    {
        abort_unless(static::canAccess(), 403);
        set_time_limit(300);

        try {
            return ActualizacionClientes::ejecutar($archivo->getRealPath(), auth()->user(), $prueba);
        } catch (RuntimeException $error) {
            // Los errores de la base también son RuntimeException, pero su texto no ayuda a la persona.
            if ($error::class !== RuntimeException::class) {
                throw $error;
            }

            $this->addError('data.archivo', $error->getMessage());

            return null;
        }
    }

    private function olvidarRevision(): void
    {
        $this->resultado = null;
        $this->revisado = null;
        $this->guardado = false;
    }

    /** @return array<string, mixed> */
    private static function resumir(ActualizacionClientes $actualizacion): array
    {
        $listas = ['errores' => $actualizacion->errores, 'cambios' => $actualizacion->cambios, 'avisos' => $actualizacion->avisos];

        return [
            'totales' => $actualizacion->totales,
            'ignoradas' => $actualizacion->ignoradas,
            ...array_map(fn (array $filas): array => ['total' => count($filas), 'filas' => array_slice($filas, 0, self::MAXIMO_FILAS)], $listas),
        ];
    }

    private function hayPorGuardar(): bool
    {
        return ($this->resultado['totales']['actualizados'] ?? 0) > 0;
    }

    private function cantidad(): string
    {
        $cantidad = $this->resultado['totales']['actualizados'] ?? 0;

        return $cantidad === 1 ? '1 cliente' : "{$cantidad} clientes";
    }
}
