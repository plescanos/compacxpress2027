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
use App\Support\ObservacionesSkus;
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
        $existente = Sku::factory()->create(['codigo' => 'A-1', 'nombre' => 'Cloro', 'pvp' => 2]);
        $ajeno = Sku::factory()->create(['codigo' => 'Z-9']);

        $pagina = Livewire::test(CargarSkus::class)
            ->fillForm(['archivos' => [
                $this->csv('productos (1).csv', "sku,nombre_sku,marca_id,pvp\nA-1,Cloro,1,5\nA-2,Jabón,1,3\nA-3,Malo,1,doce\n"),
                $this->csv('marca.csv', "id,marca\n1,Compac\n"),
            ]])
            ->call('revisar')
            ->assertHasNoFormErrors()
            ->assertSee('Se crearán 1 y se actualizarán 1.')
            ->assertSee('Cambiarán de precio')
            ->assertSee('"doce"')
            ->assertSee('Cargar 2 SKU');

        $this->assertSame([2.0, 2], [$existente->fresh()->precioConIva(), Sku::count()]);

        $pagina->call('cargar')->assertHasNoFormErrors()->assertSee('Ver los SKU')->assertDontSee('Cargar 2 SKU');

        $this->assertSame([5.0, 'Compac'], [$existente->fresh()->precioConIva(), $existente->fresh()->marca]);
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

        $this->assertSame([[2, 'A-1', 'CLORO', 'ALCOHOL']], $pagina->get('resultado')['cambiosDeNombre']['filas']);
        $this->assertSame(1, $pagina->get('resultado')['totales']['codigos_repetidos']);

        // Se corrigen en la revisión, con el código propuesto o con otro, y se cargan sin volver a subir el archivo.
        $pagina->callAction('corregirCodigo', ['codigo' => 'A-1'], ['fila' => 2])->assertHasFormErrors(['codigo'])->unmountAction()
            ->callAction('corregirCodigo', ['codigo' => 'al-1'], ['fila' => 2])
            ->callAction('corregirCodigo', arguments: ['fila' => 5])
            ->assertDontSee('ya salió en la fila')
            ->assertDontSee('Códigos que ya existen con otro nombre')
            ->call('cargar');

        $this->assertSame(['A-1' => 'CLORO', 'A-2' => 'JABON', 'A-3' => 'CERA', 'A-4' => 'OTRA CERA', 'AL-1' => 'ALCOHOL'], Sku::orderBy('codigo')->pluck('nombre', 'codigo')->all());
    }

    public function test_identical_skus_are_not_saved_until_something_tells_them_apart(): void
    {
        $cloro = Sku::factory()->create(['codigo' => 'A-1', 'nombre' => 'Cloro', 'presentacion' => '1 Galón', 'marca' => null, 'peso_kg' => 3.785]);

        $pagina = Livewire::test(CargarSkus::class)
            ->fillForm(['archivos' => [$this->csv('a.csv', "codigo,nombre,presentacion\nA-1,Cloro,1 Galón\nB-1,CLORO,1 Galón\nB-2,Cloro,500 ml\nB-3,Cera,1 Galón\nB-4,Cera,1 Galón\n")]])
            ->call('revisar')
            ->assertSee('Nombres repetidos sin diferencial (2)')
            ->assertSeeHtml(SkuResource::getUrl('edit', ['record' => $cloro->id]));

        $this->assertSame([[3, 'B-1', 'CLORO', 'A-1'], [6, 'B-4', 'CERA', 'B-3']], $pagina->get('resultado')['nombresRepetidos']['filas']);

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

        $this->assertSame([[4, 'A-3', 'JABÓN', 'A-1']], $pagina->get('resultado')['nombresRepetidos']['filas']);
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
        $archivos = fn (): array => ['archivos' => [$this->csv('productos.csv', "codigo,nombre,subcategoria_id,mod_pvp\nA-1,Sellado,9,1\nA-2,Gorra,21,\n")]];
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
            $ve ? $carga->assertSee('Factor de flete por revisar') : $carga->assertDontSee('mod_pvp');
            $this->assertSame($ve, $carga->get('resultado')['etiquetadas'] !== []);
        }
    }

    public function test_files_changed_after_the_review_must_be_reviewed_again(): void
    {
        Livewire::test(CargarSkus::class)
            ->fillForm(['archivos' => [$this->csv('a.csv', "codigo,nombre,pvp\nA-1,Cloro,2\n")]])
            ->call('revisar')
            ->fillForm(['archivos' => [$this->csv('b.csv', "codigo,nombre,pvp\nB-1,Otro,2\n")]])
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
            ->fillForm(['archivos' => [$this->csv('productos.csv', "sku,nombre_sku,marca_id,pvp\nA-1,Cloro,1,5\nA-2,Jabón,1,3\n")]])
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

    /**
     * Descarga las observaciones, llena las columnas nuevas y devuelve el Excel como CSV para subirlo.
     *
     * @param  array<int, array<string, string>>  $cambios  fila del archivo => columna => valor
     * @return array{0: UploadedFile, 1: array<int|string, array<string, mixed>>}
     */
    private function corregirObservaciones(string $productos, array $cambios): array
    {
        $entrada = tempnam(sys_get_temp_dir(), 'productos');
        $excel = tempnam(sys_get_temp_dir(), 'repetidos');
        file_put_contents($entrada, $productos);
        ObservacionesSkus::descargar($excel, [CargaSkus::PRODUCTOS => $entrada]);
        $filas = array_values(iterator_to_array(LectorTabla::leer($excel)));
        $lineas = [array_keys($filas[0])];

        foreach ($filas as $fila) {
            $lineas[] = array_values([...$fila, ...$cambios[$fila['fila_del_archivo']] ?? []]);
        }

        $csv = implode("\n", array_map(fn (array $celdas): string => implode(',', array_map(fn (mixed $celda): string => '"'.str_replace('"', '""', (string) $celda).'"', $celdas)), $lineas));

        return [$this->csv('sku-observaciones.csv', $csv), array_column($filas, null, 'fila_del_archivo')];
    }

    public function test_it_corrects_all_the_repeated_ones_in_excel_and_loads_them_at_once(): void
    {
        $this->actingAs($this->empleado('it'));
        $cloro = Sku::factory()->create(['codigo' => 'A-1', 'nombre' => 'Cloro', 'presentacion' => null, 'marca' => null, 'peso_kg' => 1]);
        $ajeno = Sku::factory()->create(['codigo' => 'Z-9', 'nombre' => 'Ajeno']);
        $productos = "codigo,nombre,peso_kg,pvp\nA-1,Cloro,1,5\nA-1,Cloro,1,6\nB-1,Cera,1,7\nB-2,CERA,1,8\nC-1,Único,1,9\nZ-9,Ajeno,1,doce\n";

        [$excel, $filas] = $this->corregirObservaciones($productos, [
            2 => ['codigo_nuevo' => 'a-10'],
            3 => ['caracteristicas_nuevas' => 'Tapa: Con dispensador'],
            5 => ['volumen_nuevo' => '20'],
        ]);

        // El segundo A-1 repite también el nombre, y se ve desde la primera descarga.
        $this->assertSame([2 => 'Código repetido; Nombre repetido', 3 => 'Código repetido; Nombre repetido; Observación', 4 => 'Nombre repetido; Observación', 5 => 'Nombre repetido; Observación', 7 => 'Error', 6 => 'Observación'], array_map(fn (array $fila): string => $fila['que_revisar'], $filas));
        $this->assertSame('fila 2', $filas[3]['igual_a']);

        $archivos = [$this->csv('productos.csv', $productos), $excel];
        $revisar = fn () => Livewire::test(CargarSkus::class)->fillForm(['archivos' => $archivos])->call('revisar')->assertHasNoFormErrors();
        $pagina = $revisar()->assertActionVisible(TestAction::make('descargarObservaciones')->schemaComponent('revision'));
        $this->assertSame([0, 0, 1], [$pagina->get('resultado.totales.codigos_repetidos'), $pagina->get('resultado.totales.nombres_repetidos'), $pagina->get('resultado.totales.con_error')]);
        $this->assertSame('A-1', $cloro->fresh()->codigo);
        $pagina->call('cargar');

        // El guardado cambia de código, no se duplica, y el que lo repetía queda con el anterior.
        $esperado = ['A-1' => 'CLORO', 'A-10' => 'CLORO', 'B-1' => 'CERA', 'B-2' => 'CERA', 'C-1' => 'ÚNICO', 'Z-9' => 'AJENO'];
        $this->assertSame($esperado, Sku::orderBy('codigo')->pluck('nombre', 'codigo')->all());
        $this->assertSame(['A-10', 5.0], [$cloro->fresh()->codigo, $cloro->fresh()->precioConIva()]);
        $this->assertEquals($ajeno->getAttributes()['pvp'], $ajeno->fresh()->pvp);

        // Repetir la misma carga no crea ni cambia nada.
        $revisar()->assertSet('resultado.totales.nuevos', 0)->assertSet('resultado.totales.actualizados', 0)->assertSet('resultado.totales.con_error', 1);
    }

    public function test_the_excel_brings_every_note_and_applies_its_corrections(): void
    {
        $this->actingAs($this->empleado('it'));
        $productos = "codigo,nombre,categoria,subcategoria_id,pvp,iva,estado,precio_por\nA-1,Sellado,Cocina,9,5,general,activo,\nA-2,Cera,,,,99,raro,\nA-3,Jabón,Cocina,,doce,general,activo,\n,Gel,Cocina,8,5,general,activo,\nA-5,Granel,Cocina,,2,general,activo,kilo\nA-6,Bien,Cocina,8,5,general,activo,\n";

        [$excel, $filas] = $this->corregirObservaciones($productos, [
            2 => ['volumen_nuevo' => '1'],
            3 => ['categoria_nueva' => 'Cocina', 'pvp_nuevo' => '11,5', 'iva_nuevo' => 'cero', 'estado_nuevo' => 'activo', 'volumen_nuevo' => '20', 'factor_de_flete_nuevo' => '0', 'grupo_nuevo' => 'Pisos', 'etiquetas_nuevas' => 'Hotel, Promoción'],
            4 => ['pvp_nuevo' => '12', 'volumen_nuevo' => '1'],
            5 => ['codigo_nuevo' => 'a-4'],
            6 => ['contenido_nuevo' => '20', 'precio_por_nuevo' => 'litro'],
        ]);

        $this->assertEqualsCanonicalizing([2, 3, 4, 5, 6], array_keys($filas));
        $this->assertStringContainsString('"20Kg. Sellado" tenía 1', $filas[2]['observacion']);
        foreach (['Quedó sin categoría', 'Estado "raro"', 'IVA "99"', 'No tiene precio', 'No tiene volumen'] as $texto) {
            $this->assertStringContainsString($texto, $filas[3]['observacion']);
        }
        $this->assertStringContainsString('"doce"', $filas[4]['observacion']);
        $this->assertSame('No tiene código.', $filas[5]['observacion']);
        $this->assertStringContainsString('falta el contenido', $filas[6]['observacion']);

        Livewire::test(CargarSkus::class)
            ->fillForm(['archivos' => [$this->csv('productos.csv', $productos), $excel]])
            ->call('revisar')
            ->assertSet('resultado.totales.nuevos', 6)
            ->assertSet('resultado.avisos.total', 0)
            ->assertSet('resultado.volumenesPorRevisar.total', 0)
            ->call('cargar');

        $cera = Sku::where('codigo', 'A-2')->sole();
        $this->assertSame([11.5, 11.5, 'activo', 'Pisos', 20.0], [$cera->precioConIva(), $cera->precioSinIva(), $cera->estado->value, $cera->grupo, $cera->peso()]);
        $this->assertFalse($cera->pagaFlete());
        $this->assertSame(['hotel', 'promocion'], $cera->etiquetas->pluck('slug')->all());
        $this->assertSame([40.0, 1.0], [Sku::where('codigo', 'A-5')->sole()->precioConIva(), Sku::where('codigo', 'A-1')->sole()->peso()]);
        $this->assertSame('GEL', Sku::where('codigo', 'A-4')->sole()->nombre);
    }

    public function test_an_excel_correction_never_replaces_another_sku(): void
    {
        $this->actingAs($this->empleado('it'));
        Sku::factory()->create(['codigo' => 'Z-9', 'nombre' => 'Ajeno']);
        $productos = "codigo,nombre\nA-1,Cloro\nA-1,Cera\n";
        [$excel] = $this->corregirObservaciones($productos, [3 => ['codigo_nuevo' => 'Z-9']]);

        Livewire::test(CargarSkus::class)
            ->fillForm(['archivos' => [$this->csv('productos.csv', $productos), $excel]])
            ->call('revisar')
            ->assertSee('El código nuevo ya es de otro SKU')
            ->assertSet('resultado.totales.nuevos', 1)
            ->assertSet('resultado.totales.actualizados', 0);

        // Con otro archivo de productos, las filas ya no son las mismas.
        Livewire::test(CargarSkus::class)
            ->fillForm(['archivos' => [$this->csv('productos.csv', "codigo,nombre\nA-1,Cera\nA-1,Cloro\n"), $excel]])
            ->call('revisar')
            ->assertHasFormErrors(['archivos'])
            ->assertSee('no coincide con su archivo de productos');
    }

    public function test_the_excel_of_repeated_ones_is_only_for_it(): void
    {
        $productos = "codigo,nombre\nA-1,Cloro\nA-1,Cera\n";
        [$excel] = $this->corregirObservaciones($productos, [3 => ['codigo_nuevo' => 'A-2']]);

        foreach (['gerente', 'superusuario'] as $rol) {
            $usuario = $rol === 'gerente' ? $this->empleado($rol) : User::factory()->superusuario()->create();
            $this->actingAs($usuario);

            Livewire::test(CargarSkus::class)
                ->fillForm(['archivos' => [$this->csv('productos.csv', $productos)]])
                ->call('revisar')
                ->assertDontSee('Descargar observaciones en Excel');
            Livewire::test(CargarSkus::class)
                ->fillForm(['archivos' => [$this->csv('productos.csv', $productos), $excel]])
                ->call('revisar')
                ->assertSee('solo lo puede subir IT');
        }

        $this->actingAs($this->empleado('it'));
        Livewire::test(CargarSkus::class)
            ->fillForm(['archivos' => [$this->csv('productos.csv', $productos)]])
            ->call('revisar')
            ->assertSee('Descargar observaciones en Excel')
            ->callAction(TestAction::make('descargarObservaciones')->schemaComponent('revision'))
            ->assertFileDownloaded('sku-observaciones.xlsx');
        $this->assertSame(0, Sku::count());
    }
}
