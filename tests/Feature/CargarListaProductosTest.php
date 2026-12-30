<?php

namespace Tests\Feature;

use App\Filament\Resources\ListasProductos\ListaProductoResource;
use App\Filament\Resources\ListasProductos\Pages\CargarListaProductos;
use App\Models\ListaProducto;
use App\Models\Sku;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Tests\TestCase;

class CargarListaProductosTest extends TestCase
{
    use RefreshDatabase;

    /** Como lo exporta Sequel Ace, en dos INSERT: un producto desactivado, uno sin SKU y uno repetido. */
    private const SQL = <<<'SQL'
        -- precios_por_cliente
        INSERT INTO `precios_por_cliente` (`id`, `id_c`, `id_p`, `factor`, `precio_con_iva`, `activo`, `nota`, `created_at`)
        VALUES
        	('1', '374', '1035', '0.6000', '39.01', '1', 'caja (12), d\'agua; ''x''', NULL),
        	('2', '374', '16', '0.7220', '2.00', '0', NULL, NULL);
        INSERT INTO `precios_por_cliente` (`id`, `id_c`, `id_p`, `factor`, `precio_con_iva`, `activo`, `nota`, `created_at`)
        VALUES
        	(3, 374, 999, 1.0000, 2.00, 1, '', NULL),
        	(4, 374, 1035, 1.0000, 2.00, 1, '', NULL),
        	(5, 374, 17, 1.0000, 2.00, 1, '', NULL),
        	(6, 374, 18, 1.0000, 2.00, NULL, '', NULL);
        SQL;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->entrarComo('it');
        Filament::setCurrentPanel('admin');
    }

    private function entrarComo(string $rol): void
    {
        $this->actingAs(User::factory()->empresa()->create()->assignRole($rol));
    }

    public function test_builds_a_new_list_from_the_old_table_only_after_reviewing_it(): void
    {
        $jabon = Sku::factory()->create(['legacy_id' => 1035, 'factor_flete' => 0]);
        $apagado = Sku::factory()->inactivo()->create(['legacy_id' => 17]);
        Sku::factory()->create(['legacy_id' => 16, 'codigo' => 'FUERA']);
        Sku::factory()->create(['legacy_id' => 18, 'codigo' => 'SIN-MARCAR']);
        $antes = ListaProducto::count();

        $pagina = Livewire::test(CargarListaProductos::class)
            ->fillForm(['nombre' => 'Lista de productos 1', 'archivo' => UploadedFile::fake()->createWithContent('precios.sql', self::SQL)])
            ->call('revisar')
            ->assertHasNoFormErrors()
            ->assertSet('resultado.porAgregar', 2)
            ->assertSet('resultado.noEncontrados.filas', [[3, '999', '', '']])
            ->assertSet('resultado.desactivados.filas.0.1', 'FUERA')
            ->assertSet('resultado.desactivados.filas.1.1', 'SIN-MARCAR')
            ->assertSet('resultado.skusInactivos.total', 1);
        $this->assertSame($antes, ListaProducto::count());

        $pagina->call('guardar');

        $lista = ListaProducto::where('nombre', 'Lista de productos 1')->sole();
        $pagina->assertRedirect(ListaProductoResource::getUrl('edit', ['record' => $lista]));
        $this->assertEqualsCanonicalizing([$jabon->id, $apagado->id], $lista->skus->modelKeys());
        // El factor del archivo es de rentabilidad: no debe terminar como factor de flete.
        $this->assertNull($lista->skus->find($jabon)->pivot->factor_flete);
    }

    public function test_adds_by_code_to_a_list_keeping_what_it_has(): void
    {
        [$viejo, $comun, $nuevo] = Sku::factory()->count(3)->create();
        $lista = ListaProducto::factory()->create();
        $lista->skus()->attach([$viejo->id => ['factor_flete' => null], $comun->id => ['factor_flete' => 0.5]]);

        Livewire::test(CargarListaProductos::class)
            ->fillForm(['lista_id' => $lista->id, 'archivo' => UploadedFile::fake()->createWithContent('lista.csv', "codigo\n{$comun->codigo}\n{$nuevo->codigo}\n")])
            ->call('revisar')
            ->assertSet('resultado.yaEstaban', 1)
            ->call('guardar');

        $this->assertEqualsCanonicalizing([$viejo->id, $comun->id, $nuevo->id], $lista->skus()->pluck('skus.id')->all());
        $this->assertEquals(0.5, $lista->skus()->find($comun)->pivot->factor_flete);
    }

    public function test_uses_the_code_when_the_old_id_is_unknown_and_keeps_only_factors_that_differ(): void
    {
        $sinId = Sku::factory()->create(['codigo' => 'A-1', 'factor_flete' => 1]);
        $igual = Sku::factory()->create(['legacy_id' => 20, 'codigo' => 'A-2', 'factor_flete' => 1]);
        // Código repetido en la tabla antigua: el SKU guardado es el del id 30, no el del 31.
        Sku::factory()->create(['legacy_id' => 30, 'codigo' => 'A-3']);

        Livewire::test(CargarListaProductos::class)
            ->fillForm(['nombre' => 'Hotel', 'archivo' => UploadedFile::fake()->createWithContent('lista.csv', "id_p,codigo,nombre,mod_pvp\n10,a-1,Uno,0.000\n20,A-2,Dos,1.000\n31,A-3,Tres,1\n")])
            ->call('revisar')
            ->assertSet('resultado.conFactor.total', 1)
            ->assertSet('resultado.noEncontrados.filas', [[4, '31', 'A-3', 'Tres']])
            ->call('guardar');

        $skus = ListaProducto::where('nombre', 'Hotel')->sole()->skus->keyBy('id');
        $this->assertCount(2, $skus);
        $this->assertEquals(0, $skus[$sinId->id]->pivot->factor_flete);
        $this->assertNotNull($skus[$sinId->id]->pivot->factor_flete);
        $this->assertNull($skus[$igual->id]->pivot->factor_flete);
    }

    public function test_a_file_with_several_clients_needs_one_and_a_change_needs_a_new_review(): void
    {
        Sku::factory()->create(['legacy_id' => 1]);
        Sku::factory()->create(['legacy_id' => 2]);
        $archivo = UploadedFile::fake()->createWithContent('precios.csv', "id_c,id_p,activo\n374,1,1\n375,2,1\n");

        $pagina = Livewire::test(CargarListaProductos::class)
            ->fillForm(['nombre' => 'Hotel', 'archivo' => $archivo])
            ->call('revisar')
            ->assertHasErrors('data.archivo')
            ->set('data.cliente', 374)
            ->call('revisar')
            ->assertSet('resultado.porAgregar', 1);

        $pagina->set('data.cliente', 375)->call('guardar');
        $this->assertFalse(ListaProducto::where('nombre', 'Hotel')->exists());
    }

    public function test_only_who_manages_lists_can_load_them(): void
    {
        $this->entrarComo('asesor');

        $this->get(ListaProductoResource::getUrl('cargar'))->assertForbidden();
    }
}
