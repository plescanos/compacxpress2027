<?php

namespace Database\Factories;

use App\Models\Cliente;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;

/**
 * @extends Factory<Cliente>
 */
class ClienteFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->cliente(),
            'codigo' => fake()->unique()->numerify('C-####'),
            'nombre_comercial' => fake()->company(),
            'ruc' => fake()->numerify('17########001'),
            'direccion' => fake()->streetAddress(),
        ];
    }

    /** El usuario ya crea su cliente al guardarse: se completan los datos de ese registro en vez de duplicarlo. */
    public function newModel(array $attributes = []): Model
    {
        $cliente = Cliente::query()->where('user_id', $attributes['user_id'] ?? null)->first() ?? new Cliente;

        return $cliente->forceFill($attributes);
    }
}
