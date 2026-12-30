<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PaginaNoEncontradaTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function direcciones(): array
    {
        return [
            'portal' => ['/portal/no-existe', '/portal'],
            'admin' => ['/admin/no-existe', '/admin'],
            'fuera de los paneles' => ['/no-existe', '/portal'],
        ];
    }

    #[DataProvider('direcciones')]
    public function test_unknown_address_shows_the_branded_page_with_the_way_back(string $direccion, string $inicio): void
    {
        $this->get($direccion)
            ->assertNotFound()
            ->assertSee('aria-label="Error 404"', false)
            ->assertDontSee('@yield')
            ->assertSee('Esta página no existe')
            ->assertSee('images/logo-compacxpress.webp')
            ->assertSee('href="'.url($inicio).'" class="boton"', false);
    }
}
