<?php

namespace Tests\Feature;

use App\Models\Cliente;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PortalInicioTest extends TestCase
{
    use RefreshDatabase;

    public function test_client_sees_its_name_and_the_four_shortcuts(): void
    {
        $cliente = Cliente::factory()->create(['nombre_comercial' => 'Hotel Andino']);

        $this->actingAs($cliente->user)->get('/portal')
            ->assertOk()
            ->assertSee('Hola, Hotel Andino')
            ->assertSeeInOrder(['Nueva orden', 'Próximamente', 'Mis órdenes', 'Próximamente', 'Videos', 'Próximamente', 'Documentos', 'Próximamente']);
    }
}
