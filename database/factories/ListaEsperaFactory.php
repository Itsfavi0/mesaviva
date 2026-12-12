<?php

namespace Database\Factories;

use App\Models\ListaEspera;
use App\Models\Turno;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ListaEspera>
 */
class ListaEsperaFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->cliente(),
            'turno_id' => Turno::factory(),
            'fecha_reserva' => fake()->dateTimeBetween('+1 day', '+20 days')->format('Y-m-d'),
            'personas' => 2,
            'estado' => 'esperando',
            'avisada_en' => null,
            'activa' => 1,
        ];
    }

    /** Ya se le avisó que se liberó una mesa; sigue viva. */
    public function avisada(): static
    {
        return $this->state(fn () => ['estado' => 'avisada', 'avisada_en' => now()]);
    }

    /** Reservó ese turno: la espera se cierra. */
    public function atendida(): static
    {
        return $this->state(fn () => ['estado' => 'atendida', 'activa' => null]);
    }

    /** Salió de la lista: se cierra. */
    public function cancelada(): static
    {
        return $this->state(fn () => ['estado' => 'cancelada', 'activa' => null]);
    }
}
