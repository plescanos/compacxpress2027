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
use Filament\Actions\Testing\TestAction;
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

    public function test_repeated_codes_are_shown_to_whoever_loads(): void
    {
        Sku::factory()->create(['codigo' => 'A-1', 'nombre' => 'Cloro']);
        Sku::factory()->create(['codigo' => 'A-2', 'nombre' => 'Jabón']);

        $pagina = Livewire::test(CargarSkus::class)
            ->fillForm(['archivos' => [$this->csv('a.csv', "codigo,nombre\nA-1,Alcohol\nA-2,JABON\nA-3,Cera\na-3,Otra cera\n")]])
            ->call('revisar')
            ->assertSee('Códigos que ya existen con otro nombre (1)')
            ->assertSee('El código está repetido: ya salió en la fila 4.');

        $this->assertSame([[2, 'A-1', 'Cloro', 'Alcohol']], $pagina->get('resultado')['cambiosDeNombre']['filas']);
        $this->assertSame(1, $pagina->get('resultado')['totales']['codigos_repetidos']);

        // Se corrigen en la revisión, con el código propuesto o con otro, y se cargan sin volver a subir el archivo.
        $pagina->callAction('corregirCodigo', ['codigo' => 'A-1'], ['fila' => 2])->assertHasFormErrors(['codigo'])->unmountAction()
            ->callAction('corregirCodigo', ['codigo' => 'al-1'], ['fila' => 2])
            ->callAction('corregirCodigo', arguments: ['fila' => 5])
            ->assertDontSee('ya salió en la fila')
            ->assertDontSee('Códigos que ya existen con otro nombre')
            ->call('cargar');

        $this->assertSame(['A-1' => 'Cloro', 'A-2' => 'JABON', 'A-3' => 'Cera', 'A-4' => 'Otra cera', 'AL-1' => 'Alcohol'], Sku::orderBy('codigo')->pluck('nombre', 'codigo')->all());
    }

    public function test_identical_skus_are_not_saved_until_something_tells_them_apart(): void
    {
        $cloro = Sku::factory()->create(['codigo' => 'A-1', 'nombre' => 'Cloro', 'presentacion' => '1 Galón', 'marca' => null, 'peso_kg' => 3.785]);

        $pagina = Livewire::test(CargarSkus::class)
            ->fillForm(['archivos' => [$this->csv('a.csv', "codigo,nombre,presentacion\nA-1,Cloro,1 Galón\nB-1,CLORO,1 Galón\nB-2,Cloro,500 ml\nB-3,Cera,1 Galón\nB-4,Cera,1 Galón\n")]])
            ->call('revisar')
            ->assertSee('Nombres repetidos sin diferencial (2)')
            ->assertSeeHtml(SkuResource::getUrl('edit', ['record' => $cloro->id]));

        $this->assertSame([[3, 'B-1', 'CLORO', 'A-1'], [6, 'B-4', 'Cera', 'B-3']], $pagina->get('resultado')['nombresRepetidos']['filas']);

        $pagina->callAction('agregarDiferencial', [], ['fila' => 3])->assertSee('Nombres repetidos sin diferencial (2)')
            ->callAction('agregarDiferencial', ['presentacion' => '20kg_sellado'], ['fila' => 3])
            ->assertSee('Nombres repetidos sin diferencial (1)')
            ->call('cargar');

        $this->assertSame(20.0, Sku::where('codigo', 'B-1')->sole()->peso());
        $this->assertSame(['A-1' => '1_galon', 'B-1' => '20kg_sellado', 'B-2' => '500_ml', 'B-3' => '1_galon'], Sku::orderBy('codigo')->pluck('presentacion', 'codigo')->all());
    }

    public function test_any_characteristic_tells_skus_apart(): void
    {
        $filas = "codigo,nombre,presentacion,caracteristicas\nA-1,Jabón,1 Galón,Tapa: normal; Aroma: Limón\nA-2,Jabón,1 Galón,aromas: Lavanda; TAPAS: NORMAL\nA-3,Jabón,1 Galón,Tapa: Normal\nA-4,Jabón,1 Galón,Tapa\n";

        $pagina = Livewire::test(CargarSkus::class)
            ->fillForm(['archivos' => [$this->csv('a.csv', $filas)]])
            ->call('revisar');

        $this->assertSame([[4, 'A-3', 'Jabón', 'A-1']], $pagina->get('resultado')['nombresRepetidos']['filas']);
        $this->assertStringContainsString('No se entiende la característica "Tapa"', $pagina->get('resultado')['errores']['filas'][0][2]);

        $pagina->callAction(TestAction::make('agregarDiferencial')->arguments(['fila' => 4]), ['caracteristicas' => [['nombre' => 'Tapa', 'valor' => 'Con dispensador']]]);
        $this->assertSame(0, $pagina->get('resultado')['nombresRepetidos']['total']);
        $pagina->call('cargar');

        $this->assertSame([['nombre' => 'Aroma', 'valor' => 'Lavanda'], ['nombre' => 'Tapa', 'valor' => 'Normal']], Sku::where('codigo', 'A-2')->sole()->caracteristicas);
        $this->assertSame([['nombre' => 'Tapa', 'valor' => 'Con dispensador']], Sku::where('codigo', 'A-3')->sole()->caracteristicas);

        Livewire::test(CargarSkus::class)
            ->fillForm(['archivos' => [$this->csv('b.csv', "codigo,caracteristicas\nA-1,Tapa: Normal; Aroma: Limón\nA-2,\n")]])
            ->call('revisar')
            ->assertSet('resultado.totales.sin_cambios', 2);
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
