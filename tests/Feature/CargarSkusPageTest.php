<?php

namespace Tests\Feature;

use App\Filament\Resources\Presentaciones\Pages\ManagePresentaciones;
use App\Filament\Resources\Skus\Pages\CargarSkus;
use App\Filament\Resources\Skus\Pages\ListSkus;
use App\Filament\Resources\Skus\SkuResource;
use App\Models\Role;
use App\Models\Sku;
use App\Models\User;
use App\Support\CargaSkus;
use App\Support\LectorTabla;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class CargarSkusPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->actingAs($this->empleado('gerente'));
        Filament::setCurrentPanel('admin');
    }

    private function empleado(string $rol): User
    {
        return User::factory()->empresa()->create()->assignRole($rol);
    }

    private function csv(string $nombre, string $texto): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($nombre, $texto);
    }

    public function test_reviews_without_saving_and_then_loads(): void
    {
        $existente = Sku::factory()->create(['codigo' => 'A-1', 'nombre' => 'Cloro', 'precio_base' => 2]);
        $ajeno = Sku::factory()->create(['codigo' => 'Z-9']);

        $pagina = Livewire::test(CargarSkus::class)
            ->fillForm(['archivos' => [
                $this->csv('productos (1).csv', "sku,nombre_sku,marca_id,precio_base\nA-1,Cloro,1,5\nA-2,Jabón,1,3\nA-3,Malo,1,doce\n"),
                $this->csv('marca.csv', "id,marca\n1,Compac\n"),
            ]])
            ->call('revisar')
            ->assertHasNoFormErrors()
            ->assertSee('Se crearán 1 y se actualizarán 1.')
            ->assertSee('Cambiarán de precio')
            ->assertSee('"doce"')
            ->assertSee('Cargar 2 SKU');

        $this->assertSame([2.0, 2], [$existente->fresh()->precio(), Sku::count()]);

        $pagina->call('cargar')->assertHasNoFormErrors()->assertSee('Ver los SKU')->assertDontSee('Cargar 2 SKU');

        $this->assertSame([5.0, 'Compac'], [$existente->fresh()->precio(), $existente->fresh()->marca]);
        $this->assertTrue(Sku::where('codigo', 'A-2')->exists());
        $this->assertTrue($ajeno->fresh()->exists);
        $this->assertSame(3, Sku::count());
    }

    public function test_only_it_sees_what_is_pending_to_confirm(): void
    {
        $archivos = fn (): array => ['archivos' => [$this->csv('productos.csv', "codigo,nombre,subcategoria_id\nA-1,Sellado,9\nA-2,Gorra,21\n")]];
        $superusuario = User::factory()->superusuario()->create();

        foreach ([[$this->empleado('gerente'), false], [$superusuario, false], [$this->empleado('it'), true]] as [$usuario, $ve]) {
            $this->actingAs($usuario);
            $carga = Livewire::test(CargarSkus::class)->fillForm($archivos())->call('revisar')->assertHasNoFormErrors()->assertSee('Cargar 2 SKU');
            $presentaciones = Livewire::test(ManagePresentaciones::class);
            $skus = Livewire::test(ListSkus::class);

            foreach ([$carga, $presentaciones, $skus] as $pantalla) {
                $ve ? $pantalla->assertSee('Volumen por revisar') : $pantalla->assertDontSee('Volumen por revisar');
            }
            $this->assertSame($ve, isset($carga->get('resultado')['volumenesPorRevisar']));
            $this->assertSame($ve, $carga->get('resultado')['etiquetadas'] !== []);
        }
    }

    public function test_files_changed_after_the_review_must_be_reviewed_again(): void
    {
        Livewire::test(CargarSkus::class)
            ->fillForm(['archivos' => [$this->csv('a.csv', "codigo,nombre,precio_base\nA-1,Cloro,2\n")]])
            ->call('revisar')
            ->fillForm(['archivos' => [$this->csv('b.csv', "codigo,nombre,precio_base\nB-1,Otro,2\n")]])
            ->call('cargar')
            ->assertNotified('Revise los archivos antes de cargarlos');

        $this->assertSame(0, Sku::count());
    }

    public function test_files_it_cannot_use_say_why(): void
    {
        $pagina = Livewire::test(CargarSkus::class);

        foreach ([
            'no es .xlsx ni .csv' => [$this->csv('fotos.pdf', 'x')],
            'No se reconoce' => [$this->csv('raro.csv', "uno,dos\n1,2\n")],
            'Falta el archivo de productos' => [$this->csv('marca.csv', "id,marca\n1,Compac\n")],
            'traen lo mismo' => [$this->csv('a.csv', "codigo,nombre\nA,B\n"), $this->csv('b.csv', "codigo,nombre\nA,B\n")],
            'no tiene filas' => [$this->csv('a.csv', "codigo,nombre\n")],
        ] as $motivo => $archivos) {
            $pagina->fillForm(['archivos' => $archivos])->call('revisar')->assertSee($motivo)->assertDontSee('Revise antes de guardar');
        }
    }

    public function test_missing_tables_are_reported_once(): void
    {
        Livewire::test(CargarSkus::class)
            ->fillForm(['archivos' => [$this->csv('productos.csv', "sku,nombre_sku,marca_id,precio_base\nA-1,Cloro,1,5\nA-2,Jabón,1,3\n")]])
            ->call('revisar')
            ->assertSee('Faltan tablas del extranet antiguo')
            ->assertSee('la necesitan 2 SKU');
    }

    public function test_the_downloaded_template_is_recognized(): void
    {
        Livewire::test(CargarSkus::class)->callAction('plantilla')->assertFileDownloaded('plantilla-skus.xlsx');

        $ruta = sys_get_temp_dir().'/plantilla-'.uniqid().'.xlsx';
        CargaSkus::plantilla($ruta);
        $this->assertSame(['productos' => $ruta], CargaSkus::reconocer(['plantilla-skus.xlsx' => $ruta]));
        $this->assertSame([], iterator_to_array(LectorTabla::leer($ruta)));
        unlink($ruta);
    }

    public function test_only_who_has_the_permission_sees_the_button_and_the_page(): void
    {
        Livewire::test(ListSkus::class)->assertActionVisible('cargar');
        $this->get(SkuResource::getUrl('cargar'))->assertOk();

        $this->actingAs($this->empleado('asesor'));
        Livewire::test(ListSkus::class)->assertActionHidden('cargar');
        $this->get(SkuResource::getUrl('cargar'))->assertForbidden();
    }

    public function test_migration_gives_the_permission_to_roles_that_manage_skus(): void
    {
        Permission::findByName('productos.cargar', 'web')->delete();
        $propio = Role::create(['name' => 'compras', 'guard_name' => 'web'])->givePermissionTo('productos.gestionar');

        (require database_path('migrations/2026_12_26_235500_add_productos_cargar_permission.php'))->up();

        $this->assertTrue($propio->fresh()->hasPermissionTo('productos.cargar'));
        $this->assertTrue(Role::findByName('it', 'web')->hasPermissionTo('productos.cargar'));
        $this->assertFalse(Role::findByName('asesor', 'web')->hasPermissionTo('productos.cargar'));
    }
}
