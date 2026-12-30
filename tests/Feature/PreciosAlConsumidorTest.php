<?php

namespace Tests\Feature;

use App\Filament\Portal\Pages\PreciosAlConsumidor;
use App\Models\Cliente;
use App\Models\ListaPrecio;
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

    private function entrarComo(string $tipo, string $ciudad = 'quito', ?float $flete = 0.15): void
    {
        $user = User::factory()->cliente()->create(['tipo_cliente' => $tipo, 'ciudad' => $ciudad]);
        Cliente::factory()->create(['user_id' => $user->id, 'flete_por_kilo' => $flete]);
        $this->actingAs($user->fresh());
    }

    public function test_franchisee_sees_the_final_prices_of_its_city_with_its_own_freight(): void
    {
        $quito = ListaPrecio::query()->where('nombre', 'Quito')->sole();
        [$incluido, $fuera] = Sku::factory()->count(2)->create(['pvp' => 30, 'peso_kg' => 20]);
        $inactivo = Sku::factory()->inactivo()->create();
        $quito->skus()->attach([$incluido->id, $inactivo->id]);
        $this->entrarComo('franquiciado');

        $this->get('/portal')->assertOk()->assertSee('Consulte cuánto cuesta un producto');
        $this->get('/portal/lista-de-precios')->assertOk();
        Livewire::test(PreciosAlConsumidor::class)
            ->assertCanSeeTableRecords([$incluido])
            ->assertCanNotSeeTableRecords([$fuera, $inactivo])
            ->assertSee('$33.00')
            ->assertDontSee('$30.00');

        $this->entrarComo('franquiciado', flete: null);
        Livewire::test(PreciosAlConsumidor::class)->assertSee('Consulte a Compac');
    }

    public function test_a_sku_with_factor_zero_costs_only_its_pvp(): void
    {
        $lista = ListaPrecio::query()->where('nombre', 'Quito')->sole();
        $lista->skus()->attach(Sku::factory()->create(['pvp' => 30, 'peso_kg' => 20, 'factor_flete' => 0]));
        $this->entrarComo('franquiciado');

        Livewire::test(PreciosAlConsumidor::class)->assertSee('$30.00')->assertDontSee('No paga flete');
    }

    public function test_says_when_the_city_has_no_list_and_uses_the_one_for_all_cities(): void
    {
        $this->entrarComo('franquiciado', 'loja');
        Livewire::test(PreciosAlConsumidor::class)->assertSee('Todavía no hay una lista de precios para Loja');

        $sku = Sku::factory()->create();
        ListaPrecio::factory()->create()->skus()->attach($sku);
        Livewire::test(PreciosAlConsumidor::class)->assertCanSeeTableRecords([$sku]);
    }

    public function test_other_clients_do_not_see_it(): void
    {
        $this->entrarComo('corporativo');

        $this->get('/portal')->assertOk()->assertDontSee('Lista de precios');
        $this->get('/portal/lista-de-precios')->assertForbidden();
    }
}
