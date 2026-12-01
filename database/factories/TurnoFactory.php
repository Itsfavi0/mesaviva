<?php

namespace Database\Factories;

use App\Models\Turno;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Turno>
 */
class TurnoFactory extends Factory
{
    public function definition(): array
    {
        return [
            'nombre' => 'Turno '.fake()->unique()->numberBetween(100, 99999),
            'hora_inicio' => '19:00:00',
            'hora_fin' => '20:30:00',
            'activo' => true,
        ];
    }
}
