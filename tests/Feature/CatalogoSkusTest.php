<?php

namespace Tests\Feature;

use App\Filament\Resources\Categorias\Pages\ManageCategorias;
use App\Filament\Resources\Presentaciones\Pages\ManagePresentaciones;
use App\Filament\Resources\Skus\Pages\ListSkus;
use App\Models\Categoria;
use App\Models\Presentacion;
use App\Models\Sku;
use App\Models\User;
use App\Support\ImportadorSkus;
use App\Support\PesoSku;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class CatalogoSkusTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->actingAs(User::factory()->empresa()->create()->assignRole('gerente'));
        Filament::setCurrentPanel('admin');
    }

    public function test_volume_is_proposed_from_the_name_and_a_typed_one_wins(): void
    {
        Livewire::test(ManagePresentaciones::class)
            ->mountAction('create')
            ->fillForm(['nombre' => '20Kg. Tambor'])
            ->assertSchemaStateSet(['contenido' => 20.0])
            ->fillForm(['nombre' => '25Kg. Tambor'])
            ->assertSchemaStateSet(['contenido' => 25.0])
            ->fillForm(['contenido' => 26])
            ->fillForm(['nombre' => '30Kg. Tambor'])
            ->callMountedAction()
            ->assertHasNoFormErrors();

        $this->assertSame(26.0, (float) Presentacion::where('slug', '30kg_tambor')->sole()->contenido);
    }

    public function test_small_volumes_count_as_one_for_freight_but_not_for_bulk_prices(): void
    {
        $sku = Sku::factory()->create(['presentacion' => 'Sachet 250 ml', 'peso_kg' => 0.25]);

        $this->assertSame([1.0, 1.0], [$sku->peso(), (float) $sku->datosPresentacion->contenido]);
        $this->assertSame(1.0, PesoSku::proponer('500_ml'));
        $this->assertSame(0.5, PesoSku::contenido('500_ml'));
        $this->assertSame([1.0, 3.785], [PesoSku::proponer('1_galon'), PesoSku::contenido('1_galon')]);
        $this->assertSame([1.0, 5.0], [Sku::factory()->make(['peso_kg' => 3.785])->peso(), PesoSku::proponer('5000_ml')]);
        $this->assertSame(0, Presentacion::where('contenido', '<=', 3.785)->where('contenido', '!=', 1)->count());
    }

    public function test_changing_a_volume_updates_the_skus_that_followed_it(): void
    {
        $this->actingAs(User::factory()->empresa()->create()->assignRole('it'));
        $sigue = Sku::factory()->create(['presentacion' => '20Kg. Sellado', 'peso_kg' => 20]);
        $propio = Sku::factory()->create(['presentacion' => '20Kg. Sellado', 'peso_kg' => 22]);
        $otra = Sku::factory()->create(['presentacion' => '1 Galón', 'peso_kg' => 20]);

        Livewire::test(ListSkus::class)
            ->filterTable('volumen_por_revisar')
            ->assertCanSeeTableRecords([$sigue, $propio])
            ->assertCanNotSeeTableRecords([$otra]);

        Livewire::test(ManagePresentaciones::class)
            ->callAction(TestAction::make(EditAction::class)->table(Presentacion::where('slug', '20kg_sellado')->sole()), ['contenido' => 1, 'volumen_por_revisar' => false])
            ->assertHasNoFormErrors();

        $this->assertSame([1.0, 22.0, 20.0], [$sigue->fresh()->peso(), $propio->fresh()->peso(), $otra->fresh()->peso()]);
        Livewire::test(ListSkus::class)->filterTable('volumen_por_revisar')->assertCanNotSeeTableRecords([$sigue, $propio]);
    }

    public function test_renaming_a_category_does_not_detach_its_skus(): void
    {
        $sku = Sku::factory()->create(['categoria' => 'Cocina']);
        $cocina = Categoria::where('slug', 'cocina')->sole();

        Livewire::test(ManageCategorias::class)
            ->callAction(TestAction::make(EditAction::class)->table($cocina), ['nombre' => 'Cocina y horno'])
            ->assertHasNoFormErrors();

        $this->assertSame('Cocina y horno', $sku->fresh()->datosCategoria->nombre);
    }

    public function test_only_unused_ones_can_be_deleted(): void
    {
        Sku::factory()->create(['categoria' => 'Cocina']);

        Livewire::test(ManageCategorias::class)
            ->assertActionHidden(TestAction::make(DeleteAction::class)->table(Categoria::where('slug', 'cocina')->sole()))
            ->assertActionVisible(TestAction::make(DeleteAction::class)->table(Categoria::where('slug', 'cosmetica')->sole()));
    }

    public function test_a_new_presentation_reads_its_content_and_cannot_repeat(): void
    {
        Livewire::test(ManagePresentaciones::class)
            ->callAction(CreateAction::class, ['nombre' => 'Caneca 25 L'])
            ->assertHasNoFormErrors()
            ->callAction(CreateAction::class, ['nombre' => 'CANECA 25 l'])
            ->assertHasFormErrors(['nombre']);

        $this->assertSame(25.0, (float) Presentacion::where('slug', 'caneca_25_l')->sole()->contenido);
    }

    public function test_who_cannot_manage_skus_cannot_open_them(): void
    {
        $this->actingAs(User::factory()->empresa()->create()->assignRole('asesor'));

        $this->get('/admin/categorias')->assertForbidden();
        $this->get('/admin/presentaciones')->assertForbidden();
    }

    public function test_migration_converts_what_skus_already_had(): void
    {
        $sku = Sku::factory()->create();
        $migracion = require database_path('migrations/2026_12_26_225000_create_categorias_and_presentaciones_tables.php');
        $migracion->down();
        DB::table('skus')->where('id', $sku->id)->update(['categoria' => 'Económica', 'presentacion' => 'Caja x 12']);

        $migracion->up();

        $this->assertSame(['economica', 'caja_x_12'], [$sku->fresh()->categoria, $sku->fresh()->presentacion]);
        $this->assertSame('Línea Económica', $sku->fresh()->datosCategoria->nombre);
        $this->assertSame('Caja x 12', $sku->fresh()->datosPresentacion->nombre);
    }

    /** @return list<string> */
    private function lista(): array
    {
        return Presentacion::ordenadas()->pluck('nombre')->all();
    }

    public function test_a_new_presentation_is_offered_its_place_by_size_within_its_unit(): void
    {
        Presentacion::query()->delete();
        foreach (['500 gr' => 5, '220 ml' => 7, '250 ml' => 8, '1000 ml' => 8, '400 gr' => 9, 'Saco' => 20] as $nombre => $orden) {
            Presentacion::create(['nombre' => $nombre, 'orden' => $orden]);
        }
        $this->assertSame(['500 gr', '220 ml', '1000 ml', '250 ml', '400 gr', 'Saco'], $this->lista());
        Presentacion::where('nombre', '1000 ml')->sole()->ubicarDespuesDe(Presentacion::where('nombre', '250 ml')->sole());

        Livewire::test(ManagePresentaciones::class)
            ->mountAction('create')
            ->fillForm(['nombre' => '230 ml'])
            ->assertMountedActionModalSee('¿Quiere ubicarla entre 220 ml y 250 ml?')
            ->callAction(TestAction::make('aceptarUbicacion')->schemaComponent('avisoUbicacion'))
            ->assertMountedActionModalDontSee('¿Quiere ubicarla')
            ->callMountedAction()
            ->assertHasNoFormErrors();
        $this->assertSame(['500 gr', '220 ml', '230 ml', '250 ml', '1000 ml', '400 gr', 'Saco'], $this->lista());

        // Elegir otro lugar obliga a decir cuál.
        Livewire::test(ManagePresentaciones::class)
            ->mountAction('create')
            ->fillForm(['nombre' => '240 ml'])
            ->callAction(TestAction::make('elegirOtraUbicacion')->schemaComponent('avisoUbicacion'))
            ->callMountedAction()
            ->assertHasFormErrors(['ubicacion'])
            ->fillForm(['ubicacion' => Presentacion::where('nombre', 'Saco')->sole()->id])
            ->callMountedAction()
            ->assertHasNoFormErrors();
        $this->assertSame('240 ml', last($this->lista()));

        // Sin responder, o al escribirla en un SKU, queda en su lugar; una sin tamaño, al final.
        Livewire::test(ManagePresentaciones::class)->callAction('create', ['nombre' => '70 ml'])->assertHasNoFormErrors();
        Sku::factory()->create(['presentacion' => '450 gr']);
        Sku::factory()->create(['presentacion' => 'Funda']);
        $this->assertSame(['500 gr', '70 ml', '220 ml', '230 ml', '250 ml', '1000 ml', '400 gr', '450 gr', 'Saco', '240 ml', 'Funda'], $this->lista());
    }

    public function test_the_list_can_be_reordered_by_dragging_or_editing_and_loading_does_not_undo_it(): void
    {
        Categoria::query()->delete();
        [$a, $b, $c] = array_map(fn (string $nombre): Categoria => Categoria::create(['nombre' => $nombre, 'orden' => 5, 'legacy_id' => ord($nombre)]), ['A', 'B', 'C']);
        $lista = fn (): array => Categoria::ordenadas()->pluck('nombre')->all();

        Livewire::test(ManageCategorias::class)->call('reorderTable', [$b->id, $a->id]);
        $this->assertSame(['B', 'A', 'C'], $lista());

        Livewire::test(ManageCategorias::class)
            ->callAction(TestAction::make(EditAction::class)->table($c), ['ubicacion' => 0])
            ->assertHasNoFormErrors();
        $this->assertSame(['C', 'B', 'A'], $lista());

        ImportadorSkus::cargarCatalogos([['id' => ord('A'), 'categoria' => 'A', 'orden' => 1]], []);
        $this->assertSame(['C', 'B', 'A'], $lista());
    }

    public function test_the_order_column_is_hidden_and_only_it_can_turn_it_on(): void
    {
        foreach ([ManagePresentaciones::class, ManageCategorias::class] as $pagina) {
            Livewire::test($pagina)->assertTableColumnHidden('orden');
        }

        $this->actingAs(User::factory()->empresa()->create()->assignRole('it'));

        foreach ([ManagePresentaciones::class, ManageCategorias::class] as $pagina) {
            $columna = Livewire::test($pagina)->assertTableColumnVisible('orden')->instance()->getTable()->getColumn('orden');
            $this->assertTrue($columna->isToggleable());
            $this->assertTrue($columna->isToggledHidden());
        }
    }
}
