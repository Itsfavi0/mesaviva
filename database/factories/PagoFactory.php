<?php

namespace Database\Factories;

use App\Models\MetodoPago;
use App\Models\Pago;
use App\Models\Reserva;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Pago>
 */
class PagoFactory extends Factory
{
    public function definition(): array
    {
        return [
            'reserva_id' => Reserva::factory(),
            'metodo_pago_id' => fn () => MetodoPago::firstOrCreate(['codigo' => 'efectivo'], ['etiqueta' => 'Efectivo'])->id,
            'monto' => fake()->randomFloat(2, 20, 500),
            'fecha_pago' => now(),
        ];
    }
}
