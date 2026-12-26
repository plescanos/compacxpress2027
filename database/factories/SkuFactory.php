<?php

namespace Database\Factories;

use App\Enums\EstadoSku;
use App\Models\Sku;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Sku>
 */
class SkuFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'codigo' => fake()->unique()->numerify('SKU-####'),
            'nombre' => ucfirst(fake()->words(3, true)),
            'categoria' => 'Limpieza',
            'precio_base' => 10,
            'peso_kg' => 1,
        ];
    }

    public function inactivo(): static
    {
        return $this->state(['estado' => EstadoSku::Inactivo]);
    }
}
