<?php

namespace Database\Factories;

use App\Enums\EstadoSku;
use App\Enums\PrecioKit;
use App\Enums\TipoSku;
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

    /** @param  list<array{0: Sku, 1: int}>  $componentes  SKU y cantidad */
    public function kit(array $componentes, ?float $precioPropio = null): static
    {
        return $this
            ->state([
                'tipo' => TipoSku::Kit,
                'precio_kit' => $precioPropio === null ? PrecioKit::Suma : PrecioKit::Propio,
                'precio_base' => $precioPropio,
            ])
            ->afterCreating(function (Sku $kit) use ($componentes): void {
                foreach ($componentes as [$sku, $cantidad]) {
                    $kit->componentes()->create(['componente_id' => $sku->id, 'cantidad' => $cantidad]);
                }
            });
    }
}
