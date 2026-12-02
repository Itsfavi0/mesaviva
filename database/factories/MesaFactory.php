<?php

namespace Database\Factories;

use App\Models\Mesa;
use App\Models\Zona;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Mesa>
 */
class MesaFactory extends Factory
{
    public function definition(): array
    {
        return [
            'zona_id' => Zona::factory(),
            'numero' => fake()->unique()->numberBetween(1, 9999),
            'piso' => 1,
            'capacidad' => fake()->randomElement([2, 4, 6, 8]),
            'pos_x' => fake()->randomFloat(2, 0, 20),
            'pos_z' => fake()->randomFloat(2, 0, 15),
            'forma' => fake()->randomElement(['redonda', 'cuadrada', 'rectangular']),
            'activa' => true,
        ];
    }

    public function inactiva(): static
    {
        return $this->state(fn () => ['activa' => false]);
    }
}
