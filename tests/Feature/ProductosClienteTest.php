<?php

namespace Tests\Feature;

use App\Filament\Resources\Clientes\ClienteResource;
use App\Filament\Resources\Clientes\Pages\EditCliente;
use App\Filament\Resources\Clientes\Pages\ListClientes;
use App\Filament\Resources\Clientes\Pages\ProductosCliente;
use App\Models\Cliente;
use App\Models\ListaProducto;
use App\Models\Sku;
use App\Models\User;
use App\Support\PrecioConsumidor;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class ProductosClienteTest extends TestCase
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

    private function cliente(?ListaProducto $lista = null, ?float $flete = 0.15): Cliente
    {
        $user = User::factory()->cliente()->create(['tipo_cliente' => 'franquiciado']);

        return Cliente::factory()->create(['user_id' => $user->id, 'flete_por_kilo' => $flete, 'lista_producto_id' => $lista?->id]);
    }

    private function pantalla(Cliente $cliente): Testable
    {
        return Livewire::test(ProductosCliente::class, ['record' => $cliente->id]);
    }

    public function test_final_price_is_pvp_plus_volume_times_freight_times_factor(): void
    {
        $cliente = $this->cliente();
        $precio = fn (array $datos): ?float => PrecioConsumidor::total(Sku::factory()->make(['pvp' => 30, 'peso_kg' => 20, ...$datos]), $cliente);

        $this->assertSame(33.0, $precio([]));
        // Hasta un galón el volumen es 1.
        $this->assertSame(30.15, $precio(['peso_kg' => 3.785]));
        // A granel, el PVP es por kilo.
        $this->assertSame(33.0, $precio(['pvp' => 1.5, 'precio_por' => 'kilo', 'contenido' => 20]));
        $this->assertSame(31.5, $precio(['factor_flete' => 0.5]));
        $this->assertSame(36.0, $precio(['factor_flete' => 2]));
        $this->assertSame(30.0, $precio(['factor_flete' => 0]));
    }

    public function test_price_is_not_shown_while_something_is_missing(): void
    {
        $sinFlete = $this->cliente(flete: null);
        $falta = fn (array $datos, Cliente $cliente): ?string => PrecioConsumidor::loQueFalta(Sku::factory()->make($datos), $cliente);

        $this->assertNull(PrecioConsumidor::total(Sku::factory()->make(), $sinFlete));
        $this->assertSame('Falta el flete', $falta([], $sinFlete));
        $this->assertSame('Falta el volumen', $falta(['peso_kg' => null], $sinFlete));
        $this->assertSame('Falta el PVP', $falta(['pvp' => null], $sinFlete));
        $this->assertSame(10.0, PrecioConsumidor::total(Sku::factory()->make(), $this->cliente(flete: 0)));

        // Con factor 0, el precio no depende del volumen ni del flete.
        $this->assertNull($falta(['peso_kg' => null, 'factor_flete' => 0], $sinFlete));
        $this->assertSame(10.0, PrecioConsumidor::total(Sku::factory()->make(['peso_kg' => null, 'factor_flete' => 0]), $sinFlete));
    }

    public function test_the_factor_of_the_client_wins_over_the_list_and_the_sku(): void
    {
        $lista = ListaProducto::factory()->create();
        $sku = Sku::factory()->create(['factor_flete' => 3]);
        $lista->skus()->attach($sku, ['factor_flete' => 2]);
        $cliente = $this->cliente($lista);
        $otro = $this->cliente($lista);

        $this->assertSame(2.0, $cliente->factorFlete($sku));
        $cliente->ponerFactor([$sku->id], 0);
        $this->assertSame([0.0, 2.0], [$cliente->factorFlete($sku), $otro->factorFlete($sku)]);

        // Vacío: vuelve al de la lista y deja de ser una excepción.
        $cliente->ponerFactor([$sku->id], null);
        $this->assertSame([2.0, 0], [$cliente->factorFlete($sku), $cliente->excepciones()->count()]);
    }

    public function test_changes_for_one_client_do_not_touch_the_others_of_its_list(): void
    {
        $lista = ListaProducto::factory()->create();
        [$uno, $dos, $extra] = Sku::factory()->count(3)->create(['pvp' => 30, 'peso_kg' => 20]);
        $lista->skus()->attach([$uno->id, $dos->id]);
        [$cliente, $otro] = [$this->cliente($lista), $this->cliente($lista)];

        $this->pantalla($cliente)
            ->assertCanSeeTableRecords([$uno, $dos])
            ->assertCanNotSeeTableRecords([$extra])
            ->assertSee('$33.00')
            ->callAction(TestAction::make('cambiarFactor')->table($uno), ['factor_flete' => 0])
            ->assertHasNoFormErrors()
            ->assertSee(['$30.00', 'Solo este cliente'])
            ->callAction(TestAction::make('quitar')->table($dos))
            ->assertCanNotSeeTableRecords([$dos])
            ->assertSee("se le quitaron: {$dos->codigo}.")
            ->callAction(TestAction::make('agregar')->table(), ['skus' => [$extra->id]])
            ->assertHasNoFormErrors()
            ->assertCanSeeTableRecords([$uno, $extra])
            ->assertSee('Agregado solo a este cliente')
            ->callAction(TestAction::make('agregar')->table(), ['skus' => [$dos->id]])
            ->assertCanSeeTableRecords([$uno, $dos, $extra])
            ->assertDontSee('se le quitaron')
            ->filterTable('excepciones')
            ->assertCanSeeTableRecords([$uno, $extra])
            ->assertCanNotSeeTableRecords([$dos]);

        $this->assertEqualsCanonicalizing([$uno->id, $dos->id], $otro->productos()->pluck('id')->all());
        $this->assertSame(1.0, $otro->factorFlete($uno));
    }

    public function test_a_changed_factor_does_not_keep_a_sku_that_left_the_list(): void
    {
        $lista = ListaProducto::factory()->create();
        [$deLista, $agregado] = Sku::factory()->count(2)->create();
        $lista->skus()->attach($deLista);
        $cliente = $this->cliente($lista);
        $cliente->agregarProductos([$agregado->id]);
        $cliente->ponerFactor([$deLista->id, $agregado->id], 2);
        // Al vaciar el factor de uno agregado, el producto se queda.
        $cliente->ponerFactor([$agregado->id], null);

        $lista->skus()->detach($deLista);

        $this->assertSame([$agregado->id], $cliente->productos()->pluck('id')->all());
        $cliente->quitarProductos([$agregado->id]);
        $this->assertSame(0, $cliente->productos()->count());
    }

    public function test_warns_when_the_list_or_the_freight_is_missing(): void
    {
        $this->pantalla($this->cliente(flete: null))->assertSee(['Este cliente no tiene una lista de productos', 'Falta el flete por kilo de este cliente']);

        $lista = ListaProducto::factory()->create(['estado' => 'inactiva']);
        $this->pantalla($this->cliente($lista))->assertSee('Su lista de productos está inactiva')->assertDontSee('Falta el flete por kilo');
    }

    public function test_the_list_is_assigned_in_the_client_form_and_filters_the_clients(): void
    {
        $lista = ListaProducto::factory()->create();
        [$cliente, $sin] = [$this->cliente(), $this->cliente()];

        Livewire::test(EditCliente::class, ['record' => $cliente->id])
            ->fillForm(['lista_producto_id' => $lista->id])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame($lista->id, $cliente->fresh()->lista_producto_id);
        Livewire::test(ListClientes::class)
            ->filterTable('lista_producto_id', $lista->id)
            ->assertCanSeeTableRecords([$cliente])
            ->assertCanNotSeeTableRecords([$sin])
            ->filterTable('lista_producto_id', 'ninguna')
            ->assertCanSeeTableRecords([$sin])
            ->assertCanNotSeeTableRecords([$cliente]);
    }

    public function test_who_only_views_clients_consults_the_prices_and_cannot_change_them(): void
    {
        $lista = ListaProducto::factory()->create();
        $sku = Sku::factory()->create(['pvp' => 30, 'peso_kg' => 20]);
        $lista->skus()->attach($sku);
        $cliente = $this->cliente($lista);
        $this->entrarComo('facturacion');

        $this->get(ClienteResource::getUrl('productos', ['record' => $cliente]))->assertOk()->assertSee('Productos y precios de');
        $this->pantalla($cliente)
            ->assertSee('$33.00')
            ->assertActionHidden(TestAction::make('agregar')->table())
            ->assertActionHidden(TestAction::make('cambiarFactor')->table($sku))
            ->assertActionHidden(TestAction::make('quitar')->table($sku));

        $this->entrarComo('despacho');
        $this->get(ClienteResource::getUrl('productos', ['record' => $cliente]))->assertForbidden();
    }

    public function test_prices_do_not_query_the_exceptions_for_each_row(): void
    {
        $lista = ListaProducto::factory()->create();
        $skus = Sku::factory()->count(5)->create();
        $lista->skus()->attach($skus);
        $cliente = $this->cliente($lista);

        DB::enableQueryLog();
        $skus->each(fn (Sku $sku): ?float => PrecioConsumidor::total($sku, $cliente));

        $this->assertCount(2, DB::getQueryLog());
    }
}
