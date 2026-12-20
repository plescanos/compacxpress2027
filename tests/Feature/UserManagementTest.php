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
        $admin = User::factory()->superusuario()->create();

        $this->actingAs($admin)->get('/admin/users')->assertOk();
        $this->actingAs($admin)->get('/admin/users/create')->assertOk();
    }

    public function test_collaborator_without_permission_cannot_see_users(): void
    {
        $produccion = User::factory()->empresa()->create();
        $produccion->assignRole('produccion');

        $this->actingAs($produccion)->get('/admin/users')->assertForbidden();
    }

    public function test_jefe_comercial_can_list_but_not_create_users(): void
    {
        $jefeComercial = User::factory()->empresa()->create();
        $jefeComercial->assignRole('jefe_comercial');

        $this->actingAs($jefeComercial)->get('/admin/users')->assertOk();
        $this->actingAs($jefeComercial)->get('/admin/users/create')->assertForbidden();
    }

    public function test_users_can_never_be_deleted(): void
    {
        $admin = User::factory()->superusuario()->create();
        $other = User::factory()->create();

        $this->assertFalse($admin->can('delete', $other));
        $this->assertFalse($admin->can('deleteAny', User::class));
    }
}
