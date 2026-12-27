<?php

namespace Database\Factories;

use App\Models\ListaPrecio;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ListaPrecio>
 */
class ListaPrecioFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nombre' => fake()->unique()->city(),
            'flete_por_kilo' => 0.25,
        ];
    }
}
