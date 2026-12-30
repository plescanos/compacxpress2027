<?php

namespace Tests\Feature;

use App\Filament\Resources\ListasProductos\ListaProductoResource;
use App\Filament\Resources\ListasProductos\Pages\CreateListaProducto;
use App\Filament\Resources\ListasProductos\Pages\EditListaProducto;
use App\Filament\Resources\ListasProductos\Pages\ViewListaProducto;
use App\Filament\Resources\ListasProductos\RelationManagers\ClientesRelationManager;
use App\Filament\Resources\ListasProductos\RelationManagers\SkusRelationManager;
use App\Models\Cliente;
use App\Models\ListaProducto;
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

class ListaProductoTest extends TestCase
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

    private function cliente(array $datos = [], array $usuario = []): Cliente
    {
        $user = User::factory()->cliente()->create(['tipo_cliente' => 'franquiciado', ...$usuario]);

        return Cliente::factory()->create(['user_id' => $user->id, 'flete_por_kilo' => 0.15, ...$datos]);
    }

    private function productos(ListaProducto $lista, string $pagina = EditListaProducto::class): Testable
    {
        return Livewire::test(SkusRelationManager::class, ['ownerRecord' => $lista, 'pageClass' => $pagina]);
    }

    public function test_migration_keeps_the_products_and_assigns_each_franchisee_the_list_it_was_using(): void
    {
        $migracion = fn (string $nombre): object => require database_path("migrations/{$nombre}.php");
        $activo = Sku::factory()->create();
        Sku::factory()->inactivo()->create();
        $migracion('2026_12_30_160100_create_cliente_sku_table')->down();
        $migracion('2026_12_30_160000_turn_listas_precios_into_listas_productos')->down();
        Schema::drop('lista_precio_sku');
        Schema::drop('listas_precios');

        // Como en una base que ya tenía listas de precios: Quito, creada con los SKU activos, otra ciudad y una para todas.
        $migracion('2026_12_27_230000_create_listas_precios_tables')->up();
        $migracion('2026_12_27_231500_drop_flete_from_listas_precios')->up();
        DB::table('listas_precios')->insert([
            ['nombre' => 'Loja vieja', 'ciudad' => 'loja', 'estado' => 'inactiva'],
            ['nombre' => 'Resto', 'ciudad' => null, 'estado' => 'activa'],
        ]);
        $clientes = [
            'Quito' => $this->cliente(usuario: ['ciudad' => 'quito']),
            'Resto' => $this->cliente(usuario: ['ciudad' => 'loja']),
            '' => $this->cliente(usuario: ['ciudad' => 'quito', 'tipo_cliente' => 'hotelero']),
        ];

        $migracion('2026_12_30_160000_turn_listas_precios_into_listas_productos')->up();
        $migracion('2026_12_30_160100_create_cliente_sku_table')->up();

        foreach ($clientes as $lista => $cliente) {
            $this->assertSame($lista ?: null, $cliente->fresh()->listaProducto?->nombre);
        }
        $this->assertSame([$activo->id], $clientes['Quito']->fresh()->productos()->pluck('id')->all());
    }

    public function test_creates_a_list_empty_or_with_all_the_active_skus(): void
    {
        $activo = Sku::factory()->create();
        Sku::factory()->inactivo()->create();

        Livewire::test(CreateListaProducto::class)
            ->fillForm(['nombre' => 'Quito'])
            ->call('create')
            ->assertHasFormErrors(['nombre'])
            ->fillForm(['nombre' => 'Hoteles'])
            ->call('create')
            ->assertHasNoFormErrors();
        Livewire::test(CreateListaProducto::class)
            ->fillForm(['nombre' => 'Franquiciados', 'incluir_todos' => true])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertCount(0, ListaProducto::query()->where('nombre', 'Hoteles')->sole()->skus);
        $this->assertSame([$activo->id], ListaProducto::query()->where('nombre', 'Franquiciados')->sole()->skus->modelKeys());
    }

    public function test_adds_and_removes_skus(): void
    {
        $lista = ListaProducto::factory()->create();
        [$uno, $dos] = Sku::factory()->count(2)->create();
        $inactivo = Sku::factory()->inactivo()->create();

        $this->productos($lista)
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

    public function test_the_factor_of_the_list_applies_to_all_its_clients_until_it_is_blank(): void
    {
        $lista = ListaProducto::factory()->create();
        [$uno, $dos] = Sku::factory()->count(2)->create(['factor_flete' => 0.5]);
        $lista->skus()->attach([$uno->id, $dos->id]);
        $clientes = [$this->cliente(['lista_producto_id' => $lista->id]), $this->cliente(['lista_producto_id' => $lista->id])];
        $factores = fn (): array => array_map(fn (Cliente $cliente): array => [$cliente->fresh()->factorFlete($uno), $cliente->fresh()->factorFlete($dos)], $clientes);

        $productos = $this->productos($lista)
            ->callAction(TestAction::make('cambiarFactor')->table($uno), ['factor_flete' => 0])
            ->assertHasNoFormErrors()
            ->assertSee('Propio de esta lista')
            ->filterTable('factor_propio')
            ->assertCanSeeTableRecords([$uno])
            ->assertCanNotSeeTableRecords([$dos]);
        $this->assertSame([[0.0, 0.5], [0.0, 0.5]], $factores());

        $productos->resetTableFilters()
            ->selectTableRecords([$uno->id, $dos->id])
            ->callAction(TestAction::make('cambiarFactorVarios')->table()->bulk(), ['factor_flete' => 2]);
        $this->assertSame([[2.0, 2.0], [2.0, 2.0]], $factores());

        $productos->callAction(TestAction::make('cambiarFactor')->table($uno), ['factor_flete' => null]);
        $this->assertSame([[0.5, 2.0], [0.5, 2.0]], $factores());
        $productos->callAction(TestAction::make('cambiarFactor')->table($uno), ['factor_flete' => -1])->assertHasFormErrors(['factor_flete']);
    }

    public function test_several_clients_share_a_list_and_each_has_only_one(): void
    {
        [$una, $otra] = ListaProducto::factory()->count(2)->create();
        $nuevo = $this->cliente(['nombre_comercial' => 'Local Norte']);
        $conOtra = $this->cliente(['nombre_comercial' => 'Local Sur', 'lista_producto_id' => $otra->id]);

        $clientes = Livewire::test(ClientesRelationManager::class, ['ownerRecord' => $una, 'pageClass' => EditListaProducto::class])
            ->callAction(TestAction::make('asignar')->table(), ['clientes' => [$nuevo->id, $conOtra->id]])
            ->assertHasNoFormErrors()
            ->assertCanSeeTableRecords([$nuevo, $conOtra]);
        $this->assertSame(0, $otra->clientes()->count());

        $clientes->callAction(TestAction::make('quitar')->table($nuevo))->assertCanNotSeeTableRecords([$nuevo]);
        $this->assertNull($nuevo->fresh()->lista_producto_id);
    }

    public function test_an_inactive_list_warns_that_its_clients_lose_the_products(): void
    {
        $lista = ListaProducto::factory()->create();
        $lista->skus()->attach(Sku::factory()->create());
        $cliente = $this->cliente(['lista_producto_id' => $lista->id]);
        $this->assertSame(1, $cliente->productos()->count());

        Livewire::test(EditListaProducto::class, ['record' => $lista->id])
            ->assertDontSee('Esta lista está inactiva')
            ->fillForm(['estado' => 'inactiva'])
            ->assertSee('Esta lista está inactiva')
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(0, $cliente->fresh()->productos()->count());
    }

    public function test_who_only_views_lists_cannot_change_them(): void
    {
        $lista = ListaProducto::factory()->create();
        $sku = Sku::factory()->create();
        $lista->skus()->attach($sku);
        // Facturación ve listas, pero no tiene permiso de SKU.
        $this->entrarComo('facturacion');

        $this->get(ListaProductoResource::getUrl('view', ['record' => $lista]))->assertOk()->assertSee($lista->nombre);
        $this->get(ListaProductoResource::getUrl('edit', ['record' => $lista]))->assertForbidden();
        // Aunque pida la pantalla de edición, el servidor no le deja cambiar la lista.
        foreach ([ViewListaProducto::class, EditListaProducto::class] as $pagina) {
            $this->productos($lista, $pagina)
                ->assertCanSeeTableRecords([$sku])
                ->assertActionHidden(TestAction::make('attach')->table())
                ->assertActionHidden(TestAction::make('agregarTodos')->table())
                ->assertActionHidden(TestAction::make('cambiarFactor')->table($sku))
                ->assertActionHidden(TestAction::make('detach')->table($sku));
            Livewire::test(ClientesRelationManager::class, ['ownerRecord' => $lista, 'pageClass' => $pagina])
                ->assertActionHidden(TestAction::make('asignar')->table());
        }

        $this->entrarComo('despacho');
        $this->get(ListaProductoResource::getUrl('index'))->assertForbidden();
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
