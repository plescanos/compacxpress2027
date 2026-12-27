<?php

namespace Tests\Feature;

use App\Filament\Resources\ListasPrecios\ListaPrecioResource;
use App\Filament\Resources\ListasPrecios\Pages\CreateListaPrecio;
use App\Filament\Resources\ListasPrecios\Pages\EditListaPrecio;
use App\Filament\Resources\ListasPrecios\Pages\ViewListaPrecio;
use App\Filament\Resources\ListasPrecios\RelationManagers\SkusRelationManager;
use App\Models\ListaPrecio;
use App\Models\Presentacion;
use App\Models\Sku;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class ListaPrecioTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->entrarComo('gerente');
        Filament::setCurrentPanel('admin');
    }

    private function entrarComo(string $rol): void
    {
        $this->actingAs(User::factory()->empresa()->create()->assignRole($rol));
    }

    private function precios(ListaPrecio $lista, string $pagina = EditListaPrecio::class): Testable
    {
        return Livewire::test(SkusRelationManager::class, ['ownerRecord' => $lista, 'pageClass' => $pagina]);
    }

    public function test_migration_creates_quito_with_the_active_skus_and_no_freight(): void
    {
        $activo = Sku::factory()->create();
        Sku::factory()->inactivo()->create();
        Schema::drop('lista_precio_sku');
        Schema::drop('listas_precios');

        (require database_path('migrations/2026_12_27_230000_create_listas_precios_tables.php'))->up();

        $quito = ListaPrecio::sole();
        $this->assertSame(['Quito', 'quito', null], [$quito->nombre, $quito->ciudad, $quito->flete_por_kilo]);
        $this->assertSame([$activo->id], $quito->skus->modelKeys());
    }

    public function test_final_price_is_pvp_plus_volume_times_freight(): void
    {
        $lista = ListaPrecio::factory()->make(['flete_por_kilo' => 0.15]);

        // Hasta un galón el volumen es 1.
        $this->assertSame(10.15, $lista->precio(Sku::factory()->make(['pvp' => 10, 'peso_kg' => 3.785])));
        $this->assertSame(33.0, $lista->precio(Sku::factory()->make(['pvp' => 30, 'peso_kg' => 20])));
        // A granel, el PVP es por kilo.
        $this->assertSame(33.0, $lista->precio(Sku::factory()->make(['pvp' => 1.5, 'precio_por' => 'kilo', 'contenido' => 20, 'peso_kg' => 20])));
    }

    public function test_price_is_not_shown_while_something_is_missing(): void
    {
        $lista = ListaPrecio::factory()->make(['flete_por_kilo' => null]);
        $sku = Sku::factory()->make();

        $this->assertNull($lista->precio($sku));
        $this->assertSame('Falta el flete', $lista->loQueFalta($sku));
        $this->assertSame('Falta el volumen', $lista->loQueFalta(Sku::factory()->make(['peso_kg' => null])));
        $this->assertSame('Falta el PVP', $lista->loQueFalta(Sku::factory()->make(['pvp' => null])));

        $lista->flete_por_kilo = 0;
        $this->assertSame(10.0, $lista->precio($sku));
    }

    public function test_creates_a_list_with_all_the_active_skus(): void
    {
        $activo = Sku::factory()->create();
        Sku::factory()->inactivo()->create();

        Livewire::test(CreateListaPrecio::class)
            ->fillForm(['nombre' => 'Quito'])
            ->call('create')
            ->assertHasFormErrors(['nombre'])
            ->fillForm(['nombre' => 'Santo Domingo', 'ciudad' => 'santo_domingo', 'flete_por_kilo' => 0.2])
            ->call('create')
            ->assertHasNoFormErrors();

        $lista = ListaPrecio::query()->where('nombre', 'Santo Domingo')->sole();
        $this->assertSame([$activo->id], $lista->skus->modelKeys());
    }

    public function test_saving_the_freight_updates_the_prices(): void
    {
        $lista = ListaPrecio::query()->where('nombre', 'Quito')->sole();
        $lista->skus()->attach(Sku::factory()->create(['pvp' => 30, 'peso_kg' => 20]));
        $precios = $this->precios($lista)->assertSee('Falta el flete');

        Livewire::test(EditListaPrecio::class, ['record' => $lista->id])
            ->assertSee('Falta el flete por kilo')
            ->fillForm(['flete_por_kilo' => 0.15])
            ->assertDontSee('Falta el flete por kilo')
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertDispatched('lista-guardada');

        $precios->dispatch('lista-guardada')->assertSee('$33.00')->assertDontSee('Falta el flete');
    }

    public function test_adds_and_removes_skus(): void
    {
        $lista = ListaPrecio::factory()->create();
        [$uno, $dos] = Sku::factory()->count(2)->create();
        $inactivo = Sku::factory()->inactivo()->create();

        $this->precios($lista)
            ->callAction(TestAction::make('attach')->table(), ['recordId' => [$uno->id]])
            ->assertHasNoFormErrors()
            ->assertCanSeeTableRecords([$uno])
            ->callAction(TestAction::make('agregarTodos')->table())
            ->assertCanSeeTableRecords([$uno, $dos])
            ->assertActionHidden(TestAction::make('agregarTodos')->table())
            ->callAction(TestAction::make('detach')->table($uno))
            ->assertCanNotSeeTableRecords([$uno, $inactivo]);

        $this->assertSame([$dos->id], $lista->skus()->pluck('skus.id')->all());
        $this->assertModelExists($uno);
    }

    public function test_who_only_views_lists_sees_final_prices_and_cannot_change_them(): void
    {
        $lista = ListaPrecio::factory()->create(['flete_por_kilo' => 0.15]);
        $sku = Sku::factory()->create(['pvp' => 30, 'peso_kg' => 20]);
        $lista->skus()->attach($sku);
        // Facturación ve listas, pero no tiene permiso de SKU.
        $this->entrarComo('facturacion');

        $this->get(ListaPrecioResource::getUrl('view', ['record' => $lista]))->assertOk()->assertSee('Lista de precios '.$lista->nombre);
        $this->get(ListaPrecioResource::getUrl('edit', ['record' => $lista]))->assertForbidden();
        $this->precios($lista, ViewListaPrecio::class)
            ->assertSee('$33.00')
            ->assertDontSee('$30.00')
            ->assertActionHidden(TestAction::make('attach')->table())
            ->assertActionHidden(TestAction::make('detach')->table($sku));
        // Aunque pida la pantalla de edición, el servidor no le deja cambiar la lista.
        $this->precios($lista)
            ->assertActionHidden(TestAction::make('attach')->table())
            ->assertActionHidden(TestAction::make('agregarTodos')->table());

        $this->entrarComo('despacho');
        $this->get(ListaPrecioResource::getUrl('index'))->assertForbidden();
    }

    public function test_volumes_to_review_are_only_marked_for_it(): void
    {
        $lista = ListaPrecio::factory()->create();
        $sku = Sku::factory()->create(['presentacion' => 'Tacho']);
        Presentacion::query()->where('slug', $sku->presentacion)->update(['volumen_por_revisar' => true]);
        $lista->skus()->attach($sku);

        $this->precios($lista)->assertDontSee('Por revisar');
        $this->entrarComo('it');
        $this->precios($lista)->assertSee('Por revisar');
    }

    public function test_permissions_reach_the_existing_roles(): void
    {
        DB::table('permissions')->where('name', 'like', 'listas.%')->delete();

        (require database_path('migrations/2026_12_27_230100_add_listas_permissions.php'))->up();

        $puede = fn (string $rol, string $permiso): bool => User::factory()->empresa()->create()->assignRole($rol)->can($permiso);
        $this->assertTrue($puede('gerente', 'listas.gestionar'));
        $this->assertTrue($puede('asesor', 'listas.ver'));
        $this->assertFalse($puede('asesor', 'listas.gestionar'));
        $this->assertFalse($puede('despacho', 'listas.ver'));
    }
}
