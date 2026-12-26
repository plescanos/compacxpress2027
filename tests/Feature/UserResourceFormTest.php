<?php

namespace Tests\Feature;

use App\Enums\ClientType;
use App\Enums\UserType;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
