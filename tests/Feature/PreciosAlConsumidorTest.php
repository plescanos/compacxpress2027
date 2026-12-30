<?php

namespace Tests\Feature;

use App\Filament\Portal\Pages\PreciosAlConsumidor;
use App\Models\Cliente;
use App\Models\ListaProducto;
use App\Models\Sku;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PreciosAlConsumidorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('portal');
    }

    private function entrarComo(string $tipo, ?ListaProducto $lista = null, ?float $flete = 0.15): Cliente
    {
        $user = User::factory()->cliente()->create(['tipo_cliente' => $tipo, 'ciudad' => 'quito']);
        $cliente = Cliente::factory()->create(['user_id' => $user->id, 'flete_por_kilo' => $flete, 'lista_producto_id' => $lista?->id]);
        $this->actingAs($user->fresh());

        return $cliente;
    }

    public function test_franchisee_sees_the_final_prices_of_its_products_with_its_own_freight(): void
    {
        $lista = ListaProducto::factory()->create();
        [$incluido, $fuera] = Sku::factory()->count(2)->create(['pvp' => 30, 'peso_kg' => 20]);
        $inactivo = Sku::factory()->inactivo()->create();
        $lista->skus()->attach([$incluido->id, $inactivo->id]);
        $this->entrarComo('franquiciado', $lista);

        $this->get('/portal')->assertOk()->assertSee('Consulte cuánto cuesta un producto');
        $this->get('/portal/lista-de-precios')->assertOk();
        Livewire::test(PreciosAlConsumidor::class)
            ->assertCanSeeTableRecords([$incluido])
            ->assertCanNotSeeTableRecords([$fuera, $inactivo])
            ->assertSee('$33.00')
            ->assertDontSee('$30.00');

        $this->entrarComo('franquiciado', $lista, flete: null);
        Livewire::test(PreciosAlConsumidor::class)->assertSee('Consulte a Compac');
    }

    public function test_its_exceptions_count_and_are_not_explained(): void
    {
        $lista = ListaProducto::factory()->create();
        [$quitado, $sinFlete] = Sku::factory()->count(2)->create(['pvp' => 30, 'peso_kg' => 20]);
        $agregado = Sku::factory()->create(['pvp' => 40, 'peso_kg' => 20]);
        $lista->skus()->attach([$quitado->id, $sinFlete->id]);
        $cliente = $this->entrarComo('franquiciado', $lista);
        $cliente->quitarProductos([$quitado->id]);
        $cliente->ponerFactor([$sinFlete->id], 0);
        $cliente->agregarProductos([$agregado->id]);

        Livewire::test(PreciosAlConsumidor::class)
            ->assertCanSeeTableRecords([$sinFlete, $agregado])
            ->assertCanNotSeeTableRecords([$quitado])
            ->assertSee(['$30.00', '$43.00'])
            ->assertDontSee('solo a este cliente');
    }

    public function test_says_when_it_has_no_products(): void
    {
        $this->entrarComo('franquiciado');

        Livewire::test(PreciosAlConsumidor::class)->assertSee('Todavía no tiene productos asignados');
    }

    public function test_other_clients_do_not_see_it(): void
    {
        $this->entrarComo('corporativo');

        $this->get('/portal')->assertOk()->assertDontSee('Lista de precios');
        $this->get('/portal/lista-de-precios')->assertForbidden();
    }
}
