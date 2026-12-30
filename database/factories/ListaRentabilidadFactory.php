<?php

namespace Database\Factories;

use App\Models\ListaRentabilidad;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ListaRentabilidad>
 */
class ListaRentabilidadFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nombre' => fake()->unique()->company(),
            'porcentaje' => 30,
        ];
    }
}
