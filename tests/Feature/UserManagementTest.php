<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_administrator_can_list_and_create_users(): void
    {
        $admin = User::factory()->administrador()->create();

        $this->actingAs($admin)->get('/admin/users')->assertOk();
        $this->actingAs($admin)->get('/admin/users/create')->assertOk();
    }

    public function test_collaborator_without_permission_cannot_see_users(): void
    {
        $produccion = User::factory()->colaborador()->create();
        $produccion->assignRole('produccion');

        $this->actingAs($produccion)->get('/admin/users')->assertForbidden();
    }

    public function test_gerencia_can_list_but_not_create_users(): void
    {
        $gerencia = User::factory()->colaborador()->create();
        $gerencia->assignRole('gerencia');

        $this->actingAs($gerencia)->get('/admin/users')->assertOk();
        $this->actingAs($gerencia)->get('/admin/users/create')->assertForbidden();
    }

    public function test_users_can_never_be_deleted(): void
    {
        $admin = User::factory()->administrador()->create();
        $other = User::factory()->create();

        $this->assertFalse($admin->can('delete', $other));
        $this->assertFalse($admin->can('deleteAny', User::class));
    }
}
