<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Auth\Pages\Login;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PanelAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/admin')->assertRedirect('/admin/login');
        $this->get('/portal')->assertRedirect('/portal/login');
    }

    public function test_home_redirects_to_client_portal(): void
    {
        $this->get('/')->assertRedirect('/portal');
    }

    public function test_staff_can_enter_admin_panel_but_not_portal(): void
    {
        $colaborador = User::factory()->colaborador()->create();

        $this->actingAs($colaborador)->get('/admin')->assertOk();
        $this->actingAs($colaborador)->get('/portal')->assertForbidden();
    }

    public function test_client_can_enter_portal_but_not_admin_panel(): void
    {
        $cliente = User::factory()->cliente()->create();

        $this->actingAs($cliente)->get('/portal')->assertOk();
        $this->actingAs($cliente)->get('/admin')->assertForbidden();
    }

    public function test_inactive_users_cannot_enter_any_panel(): void
    {
        $this->actingAs(User::factory()->administrador()->inactivo()->create())
            ->get('/admin')->assertForbidden();

        $this->actingAs(User::factory()->cliente()->inactivo()->create())
            ->get('/portal')->assertForbidden();
    }

    public function test_login_with_correct_password_records_last_login(): void
    {
        $user = User::factory()->colaborador()->create(['password' => 'clave-segura-123']);
        Filament::setCurrentPanel('admin');

        Livewire::test(Login::class)
            ->set('data.email', $user->email)
            ->set('data.password', 'clave-segura-123')
            ->call('authenticate')
            ->assertHasNoErrors();

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->last_login_at);
    }

    public function test_login_with_wrong_password_fails(): void
    {
        $user = User::factory()->colaborador()->create(['password' => 'clave-segura-123']);
        Filament::setCurrentPanel('admin');

        Livewire::test(Login::class)
            ->set('data.email', $user->email)
            ->set('data.password', 'otra-clave')
            ->call('authenticate')
            ->assertHasErrors(['data.email']);

        $this->assertGuest();
    }

    public function test_client_cannot_log_into_admin_panel(): void
    {
        $user = User::factory()->cliente()->create(['password' => 'clave-segura-123']);
        Filament::setCurrentPanel('admin');

        Livewire::test(Login::class)
            ->set('data.email', $user->email)
            ->set('data.password', 'clave-segura-123')
            ->call('authenticate')
            ->assertHasErrors(['data.email']);

        $this->assertGuest();
    }
}
