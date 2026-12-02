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
    /**
     * Número de la próxima mesa fabricada. Es un contador y no un número al azar: con el azar, una
     * prueba que fija «mesa 31» podía chocar (1 de cada 5.000 corridas) con una mesa fabricada.
     * Empieza en 1000, lejos de los números fijos que usan las pruebas (1, 2, 31, 47...).
     */
    private static int $siguienteNumero = 1000;

    public function definition(): array
    {
        return [
            'zona_id' => Zona::factory(),
            'numero' => self::$siguienteNumero++,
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
