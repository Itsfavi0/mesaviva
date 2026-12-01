<?php

namespace Database\Factories;

use App\Models\Alergeno;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Alergeno>
 */
class AlergenoFactory extends Factory
{
    public function definition(): array
    {
        return [
            'nombre' => fake()->unique()->word(),
        ];
    }
}
