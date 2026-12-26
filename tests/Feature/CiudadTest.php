<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Ciudad;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CiudadTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_city_is_formatted_and_slugged(): void
    {
        $user = User::factory()->create(['ciudad' => '  santo   DOMINGO ']);

        $this->assertSame('Santo Domingo', $user->ciudad);
        $this->assertSame('santo-domingo', $user->ciudad_slug);
    }

    public function test_existing_city_is_reused_by_slug(): void
    {
        User::factory()->create(['ciudad' => 'Durán']);
        $otro = User::factory()->create(['ciudad' => 'DURAN']);

        $this->assertSame('Durán', $otro->ciudad);
        $this->assertSame(['Durán'], Ciudad::opciones());
    }

    public function test_empty_city_is_null(): void
    {
        $user = User::factory()->create(['ciudad' => '   ']);

        $this->assertNull($user->ciudad);
        $this->assertNull($user->ciudad_slug);
    }
}
