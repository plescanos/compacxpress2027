<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaginaSinAccesoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_staff_in_the_portal_is_told_it_is_for_clients(): void
    {
        foreach ([User::factory()->superusuario()->create(), User::factory()->empresa()->create()] as $personal) {
            $this->actingAs($personal)->get('/portal')
                ->assertForbidden()
                ->assertSee('Este es el portal de clientes')
                ->assertSee('href="'.url('/admin').'"', false)
                ->assertSee('Cerrar sesión');
        }
    }

    public function test_client_in_admin_is_told_to_contact_the_advisor(): void
    {
        $this->actingAs(User::factory()->cliente()->create())->get('/admin')
            ->assertForbidden()
            ->assertSee('Usted no es administrador')
            ->assertSee('contacte a su asesor')
            ->assertSee('href="'.url('/portal').'"', false);
    }

    public function test_inactive_accounts_are_told_so_instead_of_being_sent_to_another_panel(): void
    {
        $this->actingAs(User::factory()->cliente()->inactivo()->create())->get('/portal')
            ->assertForbidden()
            ->assertSee('Su cuenta está inactiva')
            ->assertSee('Contacte a su asesor')
            ->assertDontSee('Usted no es administrador');

        $this->actingAs(User::factory()->empresa()->inactivo()->create())->get('/portal')
            ->assertForbidden()
            ->assertSee('Pida a un administrador')
            ->assertDontSee('Ir a la administración');
    }

    public function test_staff_without_the_permission_is_told_it_is_about_the_role(): void
    {
        $this->actingAs(User::factory()->empresa()->create())->get('/admin/roles')
            ->assertForbidden()
            ->assertSee('Su rol no incluye esta sección');
    }

    public function test_the_page_lets_a_blocked_user_log_out(): void
    {
        $this->actingAs(User::factory()->superusuario()->create())->post('/salir/portal')
            ->assertRedirect('/portal/login');

        $this->assertGuest();
    }
}
