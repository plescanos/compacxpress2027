<?php

namespace Tests\Feature;

use App\Filament\Resources\Clientes\Pages\CreateCliente;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\User;
use App\Support\Ciudad;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CiudadTest extends TestCase
{
    use RefreshDatabase;

    public function test_city_is_stored_as_slug_and_shown_by_name(): void
    {
        $user = User::factory()->create(['ciudad' => '  santo   DOMINGO ']);

        $this->assertDatabaseHas('users', ['id' => $user->id, 'ciudad' => 'santo_domingo']);
        $this->assertSame('Santo Domingo', Ciudad::nombre($user->ciudad));
        $this->assertSame('Durán', Ciudad::nombre('duran'));
        $this->assertSame('Pueblo Inventado', Ciudad::nombre('pueblo_inventado'));
    }

    public function test_same_city_written_differently_is_not_duplicated(): void
    {
        User::factory()->create(['ciudad' => 'Durán']);
        User::factory()->create(['ciudad' => 'DURAN']);

        $this->assertSame(['duran' => 'Durán'], Ciudad::opciones());
    }

    public function test_empty_city_is_null(): void
    {
        $this->assertNull(User::factory()->create(['ciudad' => '   '])->ciudad);
    }

    public function test_suggests_registered_cities_first_and_ecuador_only_when_none_matches(): void
    {
        $this->assertSame('Riobamba', Ciudad::buscar('rio')['riobamba']);
        $this->assertGreaterThan(1, count(Ciudad::buscar('rio')));

        User::factory()->create(['ciudad' => 'Riobamba']);

        $this->assertSame(['riobamba' => 'Riobamba'], Ciudad::buscar('Río'));
        $this->assertArrayHasKey('latacunga', Ciudad::buscar('lata'));
        $this->assertSame([], Ciudad::buscar('xyzw'));
    }

    public function test_exact_city_is_offered_even_if_a_registered_one_is_similar(): void
    {
        User::factory()->create(['ciudad' => 'San José de Chimbo']);

        $this->assertSame(['san_jose_de_chimbo'], array_keys(Ciudad::buscar('san jo')));
        User::factory()->create(['ciudad' => 'Puerto Quito']);
        $this->assertSame(['puerto_quito', 'quito'], array_keys(Ciudad::buscar('quito')));
    }

    public function test_form_offers_to_add_an_unknown_city(): void
    {
        $this->actingAs(User::factory()->superusuario()->create());
        Filament::setCurrentPanel('admin');

        Livewire::test(CreateCliente::class)->assertFormFieldExists(
            'acceso.ciudad',
            fn (Select $field): bool => $field->getSearchResults('pueblo nuevo xyz') === ['pueblo_nuevo_xyz' => 'Pueblo Nuevo Xyz (nueva)'],
        );
    }

    public function test_list_shows_the_name_and_finds_it_with_spaces(): void
    {
        $this->actingAs(User::factory()->superusuario()->create());
        Filament::setCurrentPanel('admin');
        $user = User::factory()->create(['ciudad' => 'Santo Domingo']);

        Livewire::test(ListUsers::class)
            ->searchTable('Santo Dom')
            ->assertCanSeeTableRecords([$user])
            ->assertSee('Santo Domingo');
    }
}
