<?php

namespace Tests\Feature;

use App\Enums\ClientType;
use App\Filament\Resources\Clientes\Pages\EditCliente;
use App\Filament\Resources\ListasRentabilidad\ListaRentabilidadResource;
use App\Filament\Resources\ListasRentabilidad\Pages\CreateListaRentabilidad;
use App\Filament\Resources\ListasRentabilidad\Pages\EditListaRentabilidad;
use App\Filament\Resources\ListasRentabilidad\Widgets\PreciosDeCompra;
use App\Models\Cliente;
use App\Models\ListaRentabilidad;
use App\Models\Sku;
use App\Models\User;
use App\Support\PrecioCompra;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class RentabilidadTest extends TestCase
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

    private function cliente(string $tipo, array $datos = []): Cliente
    {
        return Cliente::factory()->create(['user_id' => User::factory()->cliente()->create(['tipo_cliente' => $tipo])->id, ...$datos]);
    }

    private function general(string $tipo): ListaRentabilidad
    {
        return ListaRentabilidad::query()->where('tipo_cliente', $tipo)->sole();
    }

    public function test_every_client_type_starts_with_a_list_without_percentage(): void
    {
        $this->assertEqualsCanonicalizing(ClientType::cases(), ListaRentabilidad::all()->pluck('tipo_cliente')->all());
        $this->assertSame(0, ListaRentabilidad::query()->whereNotNull('porcentaje')->count());
    }

    public function test_purchase_price_is_pvp_without_vat_minus_the_percentage(): void
    {
        $lista = ListaRentabilidad::factory()->create(['porcentaje' => 30]);

        $conIva = Sku::factory()->create(['pvp' => 11.5]);
        $this->assertSame(7.0, PrecioCompra::sinIva($conIva, $lista));
        $this->assertSame(8.05, PrecioCompra::conIva($conIva, $lista));

        $ivaCero = Sku::factory()->create(['pvp' => 10, 'iva' => 'cero']);
        $this->assertSame([7.0, 7.0], [PrecioCompra::sinIva($ivaCero, $lista), PrecioCompra::conIva($ivaCero, $lista)]);
        // El flete no entra: el volumen no cambia el precio de compra.
        $this->assertSame(7.0, PrecioCompra::sinIva(Sku::factory()->create(['pvp' => 11.5, 'peso_kg' => 20]), $lista));
    }

    public function test_a_sku_can_have_its_own_percentage_and_go_back_to_the_general_one(): void
    {
        $lista = ListaRentabilidad::factory()->create(['porcentaje' => 30]);
        $otra = ListaRentabilidad::factory()->create(['porcentaje' => 10]);
        $sku = Sku::factory()->create(['pvp' => 11.5]);

        $lista->ponerPorcentaje([$sku->id], 0);
        $this->assertSame(10.0, PrecioCompra::sinIva($sku, $lista));
        $this->assertSame(9.0, PrecioCompra::sinIva($sku, $otra));

        $lista->ponerPorcentaje([$sku->id], null);
        $this->assertSame(7.0, PrecioCompra::sinIva($sku, $lista));
    }

    public function test_says_what_is_missing(): void
    {
        $sinPorcentaje = ListaRentabilidad::factory()->create(['porcentaje' => null]);
        $sku = Sku::factory()->create();

        $this->assertNull(PrecioCompra::sinIva($sku, $sinPorcentaje));
        $this->assertSame('Falta el porcentaje', PrecioCompra::loQueFalta($sku, $sinPorcentaje));
        $this->assertSame('Falta el porcentaje', PrecioCompra::loQueFalta($sku, null));
        $this->assertSame('Falta el PVP', PrecioCompra::loQueFalta(Sku::factory()->create(['pvp' => null]), $sinPorcentaje));
    }

    public function test_client_uses_its_own_list_or_the_general_one_of_its_type(): void
    {
        $especial = ListaRentabilidad::factory()->create();
        $franquiciado = $this->cliente('franquiciado');
        $conAcuerdo = $this->cliente('franquiciado', ['lista_rentabilidad_id' => $especial->id]);

        $this->assertTrue($franquiciado->listaRentabilidad()->is($this->general('franquiciado')));
        $this->assertTrue($conAcuerdo->listaRentabilidad()->is($especial));
        $this->assertSame([$franquiciado->id], $this->general('franquiciado')->clientes()->pluck('id')->all());
        $this->assertSame([$conAcuerdo->id], $especial->clientes()->pluck('id')->all());

        $especial->update(['estado' => 'inactiva']);
        $this->assertTrue($conAcuerdo->fresh()->listaRentabilidad()->is($this->general('franquiciado')));
        $this->assertSame(2, $this->general('franquiciado')->clientes()->count());
    }

    public function test_creates_a_list_and_a_type_has_only_one_general_list(): void
    {
        Livewire::test(CreateListaRentabilidad::class)
            ->fillForm(['nombre' => 'Hoteles grandes', 'tipo_cliente' => 'hotelero', 'porcentaje' => 100])
            ->call('create')
            ->assertHasFormErrors(['tipo_cliente', 'porcentaje'])
            ->fillForm(['tipo_cliente' => null, 'porcentaje' => 25.5])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame('25.50', ListaRentabilidad::query()->where('nombre', 'Hoteles grandes')->sole()->porcentaje);
    }

    public function test_saving_the_percentage_updates_the_prices(): void
    {
        $lista = $this->general('franquiciado');
        Sku::factory()->create(['pvp' => 11.5]);
        $precios = Livewire::test(PreciosDeCompra::class, ['record' => $lista])->assertSee('Falta el porcentaje');

        Livewire::test(EditListaRentabilidad::class, ['record' => $lista->id])
            ->assertSee('Falta el porcentaje de rentabilidad')
            ->fillForm(['porcentaje' => 30])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertDispatched('rentabilidad-guardada');

        $precios->dispatch('rentabilidad-guardada')->assertSee('$7.00 + IVA')->assertSee('$8.05 con IVA');
    }

    public function test_changes_the_percentage_of_one_or_several_skus(): void
    {
        $lista = ListaRentabilidad::factory()->create(['porcentaje' => 30]);
        [$uno, $dos] = Sku::factory()->count(2)->create(['pvp' => 11.5]);

        $precios = Livewire::test(PreciosDeCompra::class, ['record' => $lista])
            ->callAction(TestAction::make('cambiar')->table($uno), ['porcentaje' => 100])
            ->assertHasFormErrors(['porcentaje'])
            ->unmountAction()
            ->callAction(TestAction::make('cambiar')->table($uno), ['porcentaje' => 20])
            ->assertHasNoFormErrors()
            ->assertSee('$8.00 + IVA')
            ->filterTable('propios')
            ->assertCanSeeTableRecords([$uno])
            ->assertCanNotSeeTableRecords([$dos])
            ->removeTableFilters()
            ->selectTableRecords([$uno, $dos])
            ->callAction(TestAction::make('cambiarVarios')->table()->bulk(), ['porcentaje' => 40]);
        $this->assertSame([40.0, 40.0], [$lista->fresh()->porcentajePropio($uno), $lista->fresh()->porcentajePropio($dos)]);

        $precios->callAction(TestAction::make('cambiar')->table($uno), ['porcentaje' => null]);
        $this->assertNull($lista->fresh()->porcentajePropio($uno));
    }

    public function test_only_who_manages_can_change_and_only_allowed_roles_can_see(): void
    {
        $lista = $this->general('corporativo');
        $lista->update(['porcentaje' => 30]);
        $sku = Sku::factory()->create(['pvp' => 11.5]);

        $this->entrarComo('jefe_comercial');
        $this->get(ListaRentabilidadResource::getUrl('view', ['record' => $lista]))->assertOk();
        $this->get(ListaRentabilidadResource::getUrl('edit', ['record' => $lista]))->assertForbidden();
        Livewire::test(PreciosDeCompra::class, ['record' => $lista])
            ->assertSee('$7.00 + IVA')
            ->assertActionHidden(TestAction::make('cambiar')->table($sku))
            ->assertActionHidden(TestAction::make('cambiarVarios')->table()->bulk());

        $this->entrarComo('asesor');
        $this->get(ListaRentabilidadResource::getUrl('index'))->assertForbidden();
        $this->get(ListaRentabilidadResource::getUrl('view', ['record' => $lista]))->assertForbidden();
    }

    public function test_the_list_is_assigned_in_the_client_file_only_by_who_manages_it(): void
    {
        $especial = ListaRentabilidad::factory()->create();
        $cliente = $this->cliente('corporativo');

        Livewire::test(EditCliente::class, ['record' => $cliente->id])
            ->fillForm(['lista_rentabilidad_id' => $especial->id])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame($especial->id, $cliente->fresh()->lista_rentabilidad_id);

        // El asesor edita clientes, pero no ve la rentabilidad ni la borra al guardar.
        $this->entrarComo('asesor');
        Livewire::test(EditCliente::class, ['record' => $cliente->id])
            ->assertFormFieldHidden('lista_rentabilidad_id')
            ->set('data.lista_rentabilidad_id', null)
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame($especial->id, $cliente->fresh()->lista_rentabilidad_id);

        $this->entrarComo('jefe_comercial');
        Livewire::test(EditCliente::class, ['record' => $cliente->id])
            ->assertFormFieldDisabled('lista_rentabilidad_id')
            ->set('data.lista_rentabilidad_id', null)
            ->call('save');
        $this->assertSame($especial->id, $cliente->fresh()->lista_rentabilidad_id);
    }

    public function test_permissions_reach_the_existing_roles(): void
    {
        DB::table('permissions')->where('name', 'like', 'rentabilidad.%')->delete();

        (require database_path('migrations/2026_12_30_140100_add_rentabilidad_permissions.php'))->up();

        $puede = fn (string $rol, string $permiso): bool => User::factory()->empresa()->create()->assignRole($rol)->can($permiso);
        $this->assertTrue($puede('gerente', 'rentabilidad.gestionar'));
        $this->assertTrue($puede('jefe_comercial', 'rentabilidad.ver'));
        $this->assertFalse($puede('jefe_comercial', 'rentabilidad.gestionar'));
        $this->assertFalse($puede('asesor', 'rentabilidad.ver'));
    }
}
