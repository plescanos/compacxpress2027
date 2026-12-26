<?php

namespace Tests\Feature;

use App\Enums\ClientType;
use App\Enums\UserStatus;
use App\Enums\UserType;
use App\Filament\Resources\Clientes\ClienteResource;
use App\Filament\Resources\Clientes\Pages\CreateCliente;
use App\Filament\Resources\Clientes\Pages\EditCliente;
use App\Filament\Resources\Clientes\Pages\ListClientes;
use App\Models\Cliente;
use App\Models\User;
use App\Support\Codigo;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class ClienteResourceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->actingAs($this->empleado('jefe_comercial'));
        Filament::setCurrentPanel('admin');
    }

    private function empleado(string $rol): User
    {
        return User::factory()->empresa()->create()->assignRole($rol);
    }

    public function test_creates_the_client_with_its_portal_user(): void
    {
        $asesor = $this->empleado('asesor');

        Livewire::test(CreateCliente::class)
            ->fillForm([
                'nombre_comercial' => 'Hotel Andino',
                'codigo' => 'C-001',
                'ruc' => '1790012345001',
                'asesor_id' => $asesor->id,
                'orden_minima' => 50,
                'flete_por_kilo' => '0.125',
                'acceso' => [
                    'name' => 'María Pérez',
                    'email' => 'maria@ejemplo.com',
                    'password' => 'clave-segura-123',
                    'tipo_cliente' => ClientType::Hotelero->value,
                    'ciudad' => 'santo domingo',
                    'status' => UserStatus::Activo->value,
                ],
            ])
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertRedirect(ClienteResource::getUrl('index'));

        $cliente = Cliente::where('codigo', 'C-001')->sole();
        $this->assertSame('Hotel Andino', $cliente->nombre_comercial);
        $this->assertSame('0.125', $cliente->flete_por_kilo);
        $this->assertTrue($cliente->asesor->is($asesor));
        $this->assertSame(UserType::Cliente, $cliente->user->tipo_usuario);
        $this->assertSame('santo_domingo', $cliente->user->ciudad);
        $this->assertTrue($cliente->user->hasRole('cliente'));
        $this->assertTrue(Hash::check('clave-segura-123', $cliente->user->password));
    }

    public function test_edits_client_and_user_data_keeping_the_password(): void
    {
        $cliente = Cliente::factory()->create();
        $cliente->user->update(['password' => 'clave-original-1', 'tipo_cliente' => ClientType::Comercial]);

        Livewire::test(EditCliente::class, ['record' => $cliente->getRouteKey()])
            ->assertFormSet(['nombre_comercial' => $cliente->nombre_comercial, 'acceso.email' => $cliente->user->email])
            ->fillForm(['nombre_comercial' => 'Nuevo nombre', 'acceso.status' => UserStatus::Inactivo->value])
            ->callAction(TestAction::make('mantenerCodigo')->schemaComponent('avisoCodigo'))
            ->call('save')
            ->assertHasNoFormErrors();

        $cliente = $cliente->fresh();
        $this->assertSame('Nuevo nombre', $cliente->nombre_comercial);
        $this->assertSame(UserStatus::Inactivo, $cliente->user->status);
        $this->assertTrue(Hash::check('clave-original-1', $cliente->user->password));
    }

    public function test_rejects_repeated_email_and_code_and_invalid_ruc(): void
    {
        $otro = Cliente::factory()->create(['codigo' => 'C-001']);
        $cliente = Cliente::factory()->create();
        $cliente->user->update(['tipo_cliente' => ClientType::Comercial]);

        Livewire::test(EditCliente::class, ['record' => $cliente->getRouteKey()])
            ->fillForm(['codigo' => 'C-001', 'ruc' => '123', 'acceso.email' => $otro->user->email])
            ->call('save')
            ->assertHasFormErrors(['codigo', 'ruc', 'acceso.email']);
    }

    public function test_repeated_code_is_reported_while_typing_with_the_next_free_one(): void
    {
        Cliente::factory()->create(['codigo' => 'CLIM-001', 'nombre_comercial' => 'Irene Montenegro']);

        Livewire::test(CreateCliente::class)
            ->set('data.codigo', ' clim-001 ')
            ->assertHasFormErrors(['codigo'])
            ->assertSee('El código CLIM-001 ya existe (Irene Montenegro). Le sugiero CLIM-002.')
            ->callAction(TestAction::make('usarCodigoSugerido')->schemaComponent('codigo'))
            ->assertFormSet(['codigo' => 'CLIM-002'])
            ->assertHasNoFormErrors(['codigo']);
    }

    public function test_code_is_proposed_from_name_and_type_until_edited_by_hand(): void
    {
        Cliente::factory()->create(['codigo' => 'CLIM-001']);

        Livewire::test(CreateCliente::class)
            ->set('data.nombre_comercial', 'Inés Martínez')
            ->assertFormSet(['codigo' => 'CLIM-002'])
            ->set('data.acceso.tipo_cliente', ClientType::Franquiciado->value)
            ->assertFormSet(['codigo' => 'CLFRIM-001'])
            ->set('data.codigo', 'ESPECIAL-7')
            ->set('data.nombre_comercial', 'Otro Nombre')
            ->assertFormSet(['codigo' => 'ESPECIAL-7']);
    }

    public function test_code_does_not_change_by_itself_when_editing(): void
    {
        $cliente = Cliente::factory()->create(['codigo' => 'CLIM-001']);

        Livewire::test(EditCliente::class, ['record' => $cliente->getRouteKey()])
            ->set('data.nombre_comercial', 'Otro Nombre')
            ->set('data.acceso.tipo_cliente', ClientType::Hotelero->value)
            ->assertFormSet(['codigo' => 'CLIM-001']);
    }

    private function franquiciado(string $codigo = 'CLFRJP-001'): Cliente
    {
        $cliente = Cliente::factory()->create(['codigo' => $codigo, 'nombre_comercial' => 'Juan Pérez']);
        $cliente->user->update(['tipo_cliente' => ClientType::Franquiciado]);

        return $cliente;
    }

    public function test_changing_type_on_edit_asks_whether_to_change_the_code(): void
    {
        $cliente = $this->franquiciado();

        Livewire::test(EditCliente::class, ['record' => $cliente->getRouteKey()])
            ->assertDontSee('¿Cambiar el código')
            ->set('data.acceso.tipo_cliente', ClientType::Hotelero->value)
            ->assertFormSet(['codigo' => 'CLFRJP-001'])
            ->assertSee(['¿Cambiar el código a CLHOJP-001?', 'Cambió el tipo de cliente de Franquiciado a Hotelero.', 'Mantener CLFRJP-001'])
            ->callAction(TestAction::make('cambiarCodigo')->schemaComponent('avisoCodigo'))
            ->assertFormSet(['codigo' => 'CLHOJP-001'])
            ->assertDontSee('¿Cambiar el código')
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('CLHOJP-001', $cliente->fresh()->codigo);
    }

    public function test_keeping_the_code_hides_the_notice_until_the_suggestion_changes(): void
    {
        $cliente = $this->franquiciado();

        Livewire::test(EditCliente::class, ['record' => $cliente->getRouteKey()])
            ->set('data.acceso.tipo_cliente', ClientType::Hotelero->value)
            ->callAction(TestAction::make('mantenerCodigo')->schemaComponent('avisoCodigo'))
            ->assertDontSee('¿Cambiar el código')
            ->set('data.acceso.tipo_cliente', ClientType::Mayorista->value)
            ->assertSee('¿Cambiar el código a CLMAJP-001?')
            ->set('data.acceso.tipo_cliente', ClientType::Hotelero->value)
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('CLFRJP-001', $cliente->fresh()->codigo);
        $this->assertSame(ClientType::Hotelero, $cliente->fresh()->user->tipo_cliente);
    }

    public function test_saving_without_choosing_asks_first(): void
    {
        foreach ([[[], 'CLHOJP-001'], [['mantener' => true], 'CLFRJP-001']] as [$eleccion, $codigoFinal]) {
            Cliente::query()->delete();
            $cliente = $this->franquiciado();

            $pagina = Livewire::test(EditCliente::class, ['record' => $cliente->getRouteKey()])
                ->set('data.acceso.tipo_cliente', ClientType::Hotelero->value)
                ->call('saveAndClose')
                ->assertActionMounted('decidirCodigo')
                ->assertNoRedirect();
            $this->assertSame(ClientType::Franquiciado, $cliente->fresh()->user->tipo_cliente);

            $pagina->callMountedAction($eleccion)
                ->assertHasNoFormErrors()
                ->assertRedirect(ClienteResource::getUrl('index'));
            $this->assertSame($codigoFinal, $cliente->fresh()->codigo);
            $this->assertSame(ClientType::Hotelero, $cliente->fresh()->user->tipo_cliente);
        }
    }

    public function test_imported_code_is_not_questioned_until_name_or_type_change(): void
    {
        Livewire::test(EditCliente::class, ['record' => $this->franquiciado('C-15')->getRouteKey()])
            ->assertDontSee('¿Cambiar el código')
            ->set('data.nombre_comercial', 'Ana Torres')
            ->assertSee(['¿Cambiar el código a CLFRAT-001?', 'Cambió el nombre comercial.']);
    }

    public function test_code_written_by_hand_or_taken_from_the_button_when_type_changes_on_create(): void
    {
        Cliente::factory()->create(['codigo' => 'CLFRJP-001']);

        Livewire::test(CreateCliente::class)
            ->set('data.nombre_comercial', 'Juan Pérez')
            ->set('data.codigo', 'CLFRJP-001')
            ->set('data.acceso.tipo_cliente', ClientType::Franquiciado->value)
            ->callAction(TestAction::make('usarCodigoSugerido')->schemaComponent('codigo'))
            ->assertFormSet(['codigo' => 'CLFRJP-002'])
            ->set('data.acceso.tipo_cliente', ClientType::Hotelero->value)
            ->assertFormSet(['codigo' => 'CLHOJP-001'])
            ->set('data.codigo', 'VIP-7')
            ->set('data.acceso.tipo_cliente', ClientType::Mayorista->value)
            ->assertFormSet(['codigo' => 'VIP-7'])
            ->assertSee('Usar CLMAJP-001');
    }

    public function test_initials_ignore_accents_and_connecting_words(): void
    {
        $this->assertSame('CLHOOS-001', Codigo::paraCliente('Óptica de la Sierra', ClientType::Hotelero));
        $this->assertSame('CLAN-001', Codigo::paraCliente('Andino 24', null));
        $this->assertNull(Codigo::paraCliente(' ', ClientType::Hotelero));
    }

    public function test_initials_skip_the_word_that_repeats_the_type(): void
    {
        $this->assertSame('CLHOCR-001', Codigo::paraCliente('Hotel Casa Real', ClientType::Hotelero));
        $this->assertSame('CLDISN-001', Codigo::paraCliente('Distribuidora Sierra Norte', ClientType::Distribuidor));
        $this->assertSame('CLFRHC-001', Codigo::paraCliente('Hotel Casa Real', ClientType::Franquiciado));
        $this->assertSame('CLHOHO-001', Codigo::paraCliente('Hotel', ClientType::Hotelero));
    }

    public function test_searches_by_part_of_the_code_in_list_and_top_bar(): void
    {
        $hotel = Cliente::factory()->create(['codigo' => 'CLHOCR-001', 'nombre_comercial' => 'Hotel Casa Real']);
        $franquicia = Cliente::factory()->create(['codigo' => 'CLFRJP-001', 'nombre_comercial' => 'Juan Pérez']);

        foreach (['clho', 'casa'] as $busqueda) {
            Livewire::test(ListClientes::class)
                ->searchTable($busqueda)
                ->assertCanSeeTableRecords([$hotel])
                ->assertCanNotSeeTableRecords([$franquicia]);

            $this->assertSame(['Hotel Casa Real'], ClienteResource::getGlobalSearchResults($busqueda)->pluck('title')->all());
        }
    }

    public function test_each_type_has_its_own_prefix(): void
    {
        $prefijos = [];
        foreach (ClientType::cases() as $tipo) {
            $prefijos[$tipo->value] = $tipo->prefijoCodigo();
        }

        $this->assertSame($prefijos, array_unique($prefijos));
        $this->assertSame([
            'hotelero' => 'HO', 'mayorista' => 'MA', 'franquiciado' => 'FR', 'distribuidor' => 'DI',
            'industrial' => 'IN', 'comercial' => 'CO', 'corporativo' => 'CR', 'interno' => 'IT',
        ], array_intersect_key($prefijos, array_flip(['hotelero', 'mayorista', 'franquiciado', 'distribuidor', 'industrial', 'comercial', 'corporativo', 'interno'])));
    }

    public function test_code_needs_a_hyphen_between_letters_and_number(): void
    {
        Livewire::test(CreateCliente::class)
            ->set('data.codigo', 'clim 001')
            ->assertFormSet(['codigo' => 'CLIM-001'])
            ->assertHasNoFormErrors(['codigo'])
            ->set('data.codigo', 'CLIM')
            ->assertSee('El código debe tener letras, guion y número, como CLFRJP-001. Le sugiero CLIM-001.')
            ->set('data.codigo', '12-CLIM')
            ->assertHasFormErrors(['codigo']);
    }

    public function test_imported_code_without_hyphen_is_kept_and_counts_as_used(): void
    {
        $importado = Cliente::factory()->create(['codigo' => 'CLIM001']);
        $importado->user->update(['tipo_cliente' => ClientType::Comercial]);

        Livewire::test(EditCliente::class, ['record' => $importado->getRouteKey()])
            ->fillForm(['telefono' => '022345678'])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame('CLIM001', $importado->fresh()->codigo);

        Livewire::test(CreateCliente::class)
            ->set('data.codigo', 'CLIM-001')
            ->assertSee('Le sugiero CLIM-002.');
    }

    public function test_suggested_code_follows_the_last_one_of_its_series(): void
    {
        foreach (['CLIM-001', 'clim002', 'CLIM-009', 'CLIM-010'] as $codigo) {
            Cliente::factory()->create(['codigo' => $codigo]);
        }

        $this->assertSame('CLIM-011', Codigo::siguiente('clim-001'));
        $this->assertSame('CLAB-001', Codigo::siguiente('CLAB'));
        $this->assertNull(Codigo::siguiente('123'));

        Cliente::factory()->create(['codigo' => 'CL-999']);
        $this->assertSame('CL-1000', Codigo::siguiente('CL-999'));
    }

    public function test_imported_client_with_bad_ruc_and_repeated_code_can_still_be_edited(): void
    {
        Cliente::factory()->create(['codigo' => 'C-001']);
        $cliente = Cliente::factory()->create(['codigo' => 'C-001', 'ruc' => 'pendiente']);
        $cliente->user->update(['tipo_cliente' => ClientType::Comercial]);

        Livewire::test(EditCliente::class, ['record' => $cliente->getRouteKey()])
            ->fillForm(['telefono' => '02 234 5678 ext. 12'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('02 234 5678 ext. 12', $cliente->fresh()->telefono);
    }

    public function test_client_users_created_elsewhere_are_listed_and_staff_is_not(): void
    {
        $cliente = User::factory()->cliente()->create()->cliente;
        $exCliente = User::factory()->cliente()->create();
        $exCliente->update(['tipo_usuario' => UserType::Empresa]);

        Livewire::test(ListClientes::class)
            ->assertCanSeeTableRecords([$cliente])
            ->assertCanNotSeeTableRecords([$exCliente->cliente]);
    }

    public function test_list_searches_sorts_and_filters(): void
    {
        $asesor = $this->empleado('asesor');
        $zeta = Cliente::factory()->create(['nombre_comercial' => 'Zeta', 'asesor_id' => $asesor->id]);
        $zeta->user->update(['ciudad' => 'Quito']);
        // Sin nombre comercial: se muestra, busca y ordena por el nombre del usuario.
        $alfa = User::factory()->cliente()->create(['name' => 'alfa', 'ciudad' => 'Ambato'])->cliente;

        Livewire::test(ListClientes::class)
            ->assertCanSeeTableRecords([$alfa, $zeta], inOrder: true)
            ->sortTable('nombre_comercial', 'desc')
            ->assertCanSeeTableRecords([$zeta, $alfa], inOrder: true)
            ->searchTable('alfa')
            ->assertCanSeeTableRecords([$alfa])
            ->assertCanNotSeeTableRecords([$zeta])
            ->searchTable('')
            ->filterTable('ciudad', 'quito')
            ->assertCanSeeTableRecords([$zeta])
            ->assertCanNotSeeTableRecords([$alfa])
            ->resetTableFilters()
            ->filterTable('asesor_id', 'ninguno')
            ->assertCanSeeTableRecords([$alfa])
            ->assertCanNotSeeTableRecords([$zeta]);
    }

    public function test_permissions_decide_who_views_and_who_edits(): void
    {
        $cliente = Cliente::factory()->create();
        $ver = ClienteResource::getUrl('view', ['record' => $cliente]);
        $editar = ClienteResource::getUrl('edit', ['record' => $cliente]);

        $this->actingAs($this->empleado('asistente_administrativo'));
        $this->get($ver)->assertOk()->assertSee('Regresar');
        $this->get($editar)->assertForbidden();
        $this->get(ClienteResource::getUrl('create'))->assertForbidden();

        $this->actingAs($this->empleado('asesor'))->get($editar)->assertOk();
        $this->actingAs($this->empleado('despacho'))->get(ClienteResource::getUrl('index'))->assertForbidden();
    }
}
