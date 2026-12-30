<?php

namespace Tests\Feature;

use App\Filament\Resources\ListasPrecios\ListaPrecioResource;
use App\Filament\Resources\ListasPrecios\Pages\CreateListaPrecio;
use App\Filament\Resources\ListasPrecios\Pages\EditListaPrecio;
use App\Filament\Resources\ListasPrecios\Pages\ViewListaPrecio;
use App\Filament\Resources\ListasPrecios\RelationManagers\SkusRelationManager;
use App\Models\Cliente;
use App\Models\ListaPrecio;
use App\Models\Presentacion;
use App\Models\Sku;
use App\Models\User;
use App\Support\PrecioConsumidor;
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

    private function franquiciado(?float $flete, string $nombre = 'Local Norte', string $ciudad = 'quito', array $usuario = []): Cliente
    {
        $user = User::factory()->cliente()->create(['tipo_cliente' => 'franquiciado', 'ciudad' => $ciudad, ...$usuario]);

        return Cliente::factory()->create(['user_id' => $user->id, 'nombre_comercial' => $nombre, 'flete_por_kilo' => $flete]);
    }

    private function precios(ListaPrecio $lista, string $pagina = EditListaPrecio::class): Testable
    {
        return Livewire::test(SkusRelationManager::class, ['ownerRecord' => $lista, 'pageClass' => $pagina]);
    }

    public function test_migration_creates_quito_with_the_active_skus(): void
    {
        $activo = Sku::factory()->create();
        Sku::factory()->inactivo()->create();
        Schema::drop('lista_precio_sku');
        Schema::drop('listas_precios');

        (require database_path('migrations/2026_12_27_230000_create_listas_precios_tables.php'))->up();

        $quito = ListaPrecio::sole();
        $this->assertSame(['Quito', 'quito'], [$quito->nombre, $quito->ciudad]);
        $this->assertSame([$activo->id], $quito->skus->modelKeys());
    }

    public function test_final_price_is_pvp_plus_volume_times_the_franchisee_freight(): void
    {
        $franquiciado = $this->franquiciado(0.15);

        // Hasta un galón el volumen es 1.
        $this->assertSame(10.15, PrecioConsumidor::total(Sku::factory()->make(['pvp' => 10, 'peso_kg' => 3.785]), $franquiciado));
        $this->assertSame(33.0, PrecioConsumidor::total(Sku::factory()->make(['pvp' => 30, 'peso_kg' => 20]), $franquiciado));
        // A granel, el PVP es por kilo.
        $this->assertSame(33.0, PrecioConsumidor::total(Sku::factory()->make(['pvp' => 1.5, 'precio_por' => 'kilo', 'contenido' => 20, 'peso_kg' => 20]), $franquiciado));
    }

    public function test_freight_factor_multiplies_the_freight_and_zero_removes_it(): void
    {
        $franquiciado = $this->franquiciado(0.15);
        $precio = fn (array $datos, ?Cliente $cliente): ?float => PrecioConsumidor::total(Sku::factory()->make(['pvp' => 30, 'peso_kg' => 20, ...$datos]), $cliente);

        $this->assertSame(33.0, $precio([], $franquiciado));
        $this->assertSame(31.5, $precio(['factor_flete' => 0.5], $franquiciado));
        $this->assertSame(36.0, $precio(['factor_flete' => 2], $franquiciado));
        $this->assertSame(30.0, $precio(['factor_flete' => 0], $franquiciado));

        // Sin flete, el precio no depende del volumen ni del franquiciado.
        $sinFlete = Sku::factory()->make(['pvp' => 30, 'peso_kg' => null, 'factor_flete' => 0]);
        $this->assertSame(30.0, PrecioConsumidor::total($sinFlete, $this->franquiciado(null)));
        $this->assertNull(PrecioConsumidor::loQueFalta($sinFlete, null));
    }

    public function test_list_says_which_skus_do_not_pay_the_normal_freight(): void
    {
        $lista = ListaPrecio::factory()->create();
        $this->franquiciado(0.15);
        $lista->skus()->attach(Sku::factory()->create(['pvp' => 30, 'peso_kg' => 20]));
        $this->precios($lista)->assertDontSee('No paga flete');

        $lista->skus()->attach(Sku::factory()->create(['pvp' => 40, 'peso_kg' => 20, 'factor_flete' => 0]));
        $lista->skus()->attach(Sku::factory()->create(['pvp' => 50, 'peso_kg' => 20, 'factor_flete' => 1.5]));
        $this->precios($lista)->assertSee(['No paga flete', '$40.00', 'Factor 1.5', '$54.50']);
    }

    public function test_price_is_not_shown_while_something_is_missing(): void
    {
        $sinFlete = $this->franquiciado(null);
        $sku = Sku::factory()->make();

        $this->assertNull(PrecioConsumidor::total($sku, $sinFlete));
        $this->assertSame('Falta el flete', PrecioConsumidor::loQueFalta($sku, $sinFlete));
        $this->assertSame('Falta el franquiciado', PrecioConsumidor::loQueFalta($sku, null));
        $this->assertSame('Falta el volumen', PrecioConsumidor::loQueFalta(Sku::factory()->make(['peso_kg' => null]), $sinFlete));
        $this->assertSame('Falta el PVP', PrecioConsumidor::loQueFalta(Sku::factory()->make(['pvp' => null]), $sinFlete));
        $this->assertSame(10.0, PrecioConsumidor::total($sku, $this->franquiciado(0)));
    }

    public function test_only_active_franchisees_of_the_city_count(): void
    {
        $norte = $this->franquiciado(0.15);
        $loja = $this->franquiciado(0.3, ciudad: 'loja');
        $this->franquiciado(0.2, usuario: ['status' => 'inactivo']);
        $this->franquiciado(0.2, usuario: ['tipo_cliente' => 'hotelero']);

        $this->assertSame([$norte->id], ListaPrecio::factory()->make(['ciudad' => 'Quito'])->franquiciados()->pluck('id')->all());
        $this->assertSame([$norte->id, $loja->id], ListaPrecio::factory()->make()->franquiciados()->pluck('id')->all());
    }

    public function test_prices_change_with_the_chosen_franchisee(): void
    {
        $lista = ListaPrecio::query()->where('nombre', 'Quito')->sole();
        $lista->skus()->attach(Sku::factory()->create(['pvp' => 30, 'peso_kg' => 20]));
        $this->franquiciado(null, 'Local Alto');
        $this->franquiciado(0.15, 'Local Norte');
        $sur = $this->franquiciado(0.2, 'Local Sur');
        $loja = $this->franquiciado(0.5, 'Local Loja', 'loja');

        // Empieza por el primero que tiene flete.
        $this->precios($lista)
            ->assertSee('Precios de Local Norte')
            ->assertSee('$33.00')
            ->filterTable('franquiciado', $sur->id)
            ->assertSee('Precios de Local Sur')
            ->assertSee('$34.00')
            ->filterTable('franquiciado', $loja->id)
            ->assertDontSee('Local Loja')
            ->assertSee('Falta el franquiciado');
    }

    public function test_warns_when_the_freight_is_missing_and_where_to_fix_it(): void
    {
        $lista = ListaPrecio::query()->where('nombre', 'Quito')->sole();

        Livewire::test(EditListaPrecio::class, ['record' => $lista->id])
            ->assertSee('No hay franquiciados activos en esta ciudad')
            ->assertDontSee('Hay franquiciados sin flete por kilo');

        $this->franquiciado(null, 'Local Alto');
        $this->franquiciado(0.15);

        foreach ([EditListaPrecio::class, ViewListaPrecio::class] as $pagina) {
            Livewire::test($pagina, ['record' => $lista->id])
                ->assertDontSee('No hay franquiciados activos en esta ciudad')
                ->assertSee('Hay franquiciados sin flete por kilo')
                ->assertSee('de: Local Alto. Escriba');
        }
    }

    public function test_changing_the_city_changes_the_franchisees(): void
    {
        $lista = ListaPrecio::query()->where('nombre', 'Quito')->sole();
        $this->franquiciado(0.15);
        $this->franquiciado(0.5, 'Local Loja', 'loja');
        $precios = $this->precios($lista)->assertSee('Precios de Local Norte');

        Livewire::test(EditListaPrecio::class, ['record' => $lista->id])
            ->fillForm(['ciudad' => 'loja'])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertDispatched('lista-guardada');

        $precios->dispatch('lista-guardada')->assertSee('Precios de Local Loja');
    }

    public function test_creates_a_list_with_all_the_active_skus(): void
    {
        $activo = Sku::factory()->create();
        Sku::factory()->inactivo()->create();

        Livewire::test(CreateListaPrecio::class)
            ->fillForm(['nombre' => 'Quito'])
            ->call('create')
            ->assertHasFormErrors(['nombre'])
            ->fillForm(['nombre' => 'Santo Domingo', 'ciudad' => 'santo_domingo'])
            ->call('create')
            ->assertHasNoFormErrors();

        $lista = ListaPrecio::query()->where('nombre', 'Santo Domingo')->sole();
        $this->assertSame([$activo->id], $lista->skus->modelKeys());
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
        $lista = ListaPrecio::factory()->create();
        $this->franquiciado(0.15);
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
