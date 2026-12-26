<?php

namespace Tests\Feature;

use App\Enums\ClientType;
use App\Enums\UserType;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\UserResource;
use App\Models\Cliente;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class UserResourceFormTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->actingAs(User::factory()->superusuario()->create());
        Filament::setCurrentPanel('admin');
    }

    public function test_client_type_is_saved_from_form_and_shown_in_list(): void
    {
        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'Local Norte',
                'email' => 'norte@ejemplo.com',
                'password' => 'clave-segura-123',
                'tipo_usuario' => UserType::Cliente->value,
                'tipo_cliente' => ClientType::Franquiciado->value,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $user = User::where('email', 'norte@ejemplo.com')->firstOrFail();
        $this->assertSame(ClientType::Franquiciado, $user->tipo_cliente);

        Livewire::test(ListUsers::class)
            ->assertTableColumnStateSet('tipo_cliente', ClientType::Franquiciado, $user)
            ->assertSee('Franquiciado');
    }

    public function test_client_created_in_users_gets_the_client_role_like_in_clientes(): void
    {
        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'Local Este',
                'email' => 'este@ejemplo.com',
                'password' => 'clave-segura-123',
                'tipo_usuario' => UserType::Cliente->value,
                'tipo_cliente' => ClientType::Comercial->value,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $user = User::where('email', 'este@ejemplo.com')->sole();
        $this->assertSame(['cliente'], $user->getRoleNames()->all());
        $this->assertNotNull($user->cliente);
    }

    public function test_staff_code_is_proposed_from_the_name_and_not_for_clients(): void
    {
        User::factory()->empresa()->create(['codigo' => 'COAT-001']);

        Livewire::test(CreateUser::class)
            ->set('data.name', 'Ana Torres')
            ->assertFormSet(['codigo' => null])
            ->set('data.tipo_usuario', UserType::Superusuario->value)
            ->assertFormSet(['codigo' => 'COAT-002'])
            ->set('data.tipo_usuario', UserType::Empresa->value)
            ->fillForm(['email' => 'ana@ejemplo.com', 'password' => 'clave-segura-123'])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame('COAT-002', User::where('email', 'ana@ejemplo.com')->value('codigo'));
    }

    public function test_changing_the_name_of_staff_asks_whether_to_change_the_code(): void
    {
        $ana = User::factory()->empresa()->create(['name' => 'Ana Torres', 'codigo' => 'COAT-001']);

        Livewire::test(EditUser::class, ['record' => $ana->getRouteKey()])
            ->set('data.name', 'Ana Vega')
            ->assertSee(['¿Cambiar el código a COAV-001?', 'Cambió el nombre de Ana Torres a Ana Vega.'])
            ->call('save')
            ->assertActionMounted('decidirCodigo')
            ->callMountedAction();

        $this->assertSame(['Ana Vega', 'COAV-001'], [$ana->fresh()->name, $ana->fresh()->codigo]);
    }

    public function test_staff_code_cannot_repeat_one_of_staff_or_clients(): void
    {
        User::factory()->empresa()->create(['name' => 'Ana Torres', 'codigo' => 'COAT-001']);
        Cliente::factory()->create(['codigo' => 'CLJP-001', 'nombre_comercial' => 'Juan Pérez']);

        Livewire::test(CreateUser::class)
            ->set('data.tipo_usuario', UserType::Empresa->value)
            ->set('data.codigo', 'coat001')
            ->assertSee('El código COAT-001 ya existe (Ana Torres). Le sugiero COAT-002.')
            ->set('data.codigo', 'CLJP-001')
            ->assertSee('El código CLJP-001 ya existe (Juan Pérez). Le sugiero CLJP-002.')
            ->fillForm(['name' => 'Otra', 'email' => 'otra@ejemplo.com', 'password' => 'clave-segura-123'])
            ->call('create')
            ->assertHasFormErrors(['codigo']);
    }

    public function test_list_shows_and_searches_codes_of_staff_and_clients(): void
    {
        $ana = User::factory()->empresa()->create(['codigo' => 'COAT-001']);
        $juan = Cliente::factory()->create(['codigo' => 'CLJP-001'])->user;

        Livewire::test(ListUsers::class)
            ->assertTableColumnStateSet('codigo', 'COAT-001', $ana)
            ->assertTableColumnStateSet('codigo', 'CLJP-001', $juan)
            ->searchTable('CLJP')
            ->assertCanSeeTableRecords([$juan])
            ->assertCanNotSeeTableRecords([$ana]);
    }

    public function test_client_type_is_required_for_clients(): void
    {
        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'Local Sur',
                'email' => 'sur@ejemplo.com',
                'password' => 'clave-segura-123',
                'tipo_usuario' => UserType::Cliente->value,
            ])
            ->call('create')
            ->assertHasFormErrors(['tipo_cliente' => 'required']);
    }

    public function test_staff_users_do_not_need_client_type(): void
    {
        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'Facturadora',
                'email' => 'factura@ejemplo.com',
                'password' => 'clave-segura-123',
                'tipo_usuario' => UserType::Empresa->value,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertNull(User::where('email', 'factura@ejemplo.com')->value('tipo_cliente'));
    }

    public function test_client_type_column_shows_na_for_staff_and_pending_for_clients_without_type(): void
    {
        $empresa = User::factory()->empresa()->create();
        $clienteSinTipo = User::factory()->cliente()->create(['tipo_cliente' => null]);

        Livewire::test(ListUsers::class)
            ->assertTableColumnStateSet('tipo_cliente', 'N/A', $empresa)
            ->assertTableColumnStateSet('tipo_cliente', 'Sin asignar', $clienteSinTipo);
    }

    public function test_save_and_close_returns_to_the_list(): void
    {
        $user = User::factory()->empresa()->create();

        Livewire::test(EditUser::class, ['record' => $user->getRouteKey()])
            ->fillForm(['name' => 'Nombre nuevo'])
            ->call('saveAndClose')
            ->assertHasNoFormErrors()
            ->assertRedirect(UserResource::getUrl('index'));

        $this->assertSame('Nombre nuevo', $user->fresh()->name);
    }

    public function test_save_stays_on_the_edit_screen(): void
    {
        $user = User::factory()->empresa()->create();

        Livewire::test(EditUser::class, ['record' => $user->getRouteKey()])
            ->fillForm(['name' => 'Otro nombre'])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNoRedirect();

        $this->assertSame('Otro nombre', $user->fresh()->name);
    }

    public function test_save_and_close_does_not_leave_when_validation_fails(): void
    {
        $user = User::factory()->empresa()->create();

        Livewire::test(EditUser::class, ['record' => $user->getRouteKey()])
            ->fillForm(['name' => ''])
            ->call('saveAndClose')
            ->assertHasFormErrors(['name' => 'required'])
            ->assertNoRedirect();
    }

    public function test_creating_a_user_returns_to_the_list(): void
    {
        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'Despacho',
                'email' => 'despacho@ejemplo.com',
                'password' => 'clave-segura-123',
                'tipo_usuario' => UserType::Empresa->value,
            ])
            ->call('create')
            ->assertRedirect(UserResource::getUrl('index'));
    }

    public function test_edit_screen_shows_save_and_close_save_and_back_buttons(): void
    {
        $user = User::factory()->empresa()->create();

        $this->get(UserResource::getUrl('edit', ['record' => $user]))
            ->assertOk()
            ->assertSeeInOrder(['Guardar y cerrar', 'Guardar', 'Regresar']);
    }

    public function test_password_hint_appears_only_when_editing(): void
    {
        $user = User::factory()->empresa()->create();

        $this->get(UserResource::getUrl('edit', ['record' => $user]))
            ->assertSee('Déjela vacía para conservar la contraseña actual.')
            ->assertSee('Sin cambios');

        $this->get(UserResource::getUrl('create'))
            ->assertDontSee('Déjela vacía para conservar la contraseña actual.');
    }

    public function test_empty_password_on_edit_keeps_the_current_one(): void
    {
        $user = User::factory()->empresa()->create(['password' => 'clave-original-1']);

        Livewire::test(EditUser::class, ['record' => $user->getRouteKey()])
            ->fillForm(['password' => ''])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertTrue(Hash::check('clave-original-1', $user->fresh()->password));
    }
}
