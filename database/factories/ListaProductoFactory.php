<?php

namespace Database\Factories;

use App\Models\ListaProducto;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ListaProducto>
 */
class ListaProductoFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nombre' => fake()->unique()->words(2, true),
        ];
    }
}
