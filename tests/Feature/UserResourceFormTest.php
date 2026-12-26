<?php

namespace Tests\Feature;

use App\Enums\ClientType;
use App\Enums\UserType;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\UserResource;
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
