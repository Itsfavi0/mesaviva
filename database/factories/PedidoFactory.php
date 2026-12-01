<?php

namespace Database\Factories;

use App\Models\EstadoPedido;
use App\Models\Pedido;
use App\Models\Reserva;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Pedido>
 */
class PedidoFactory extends Factory
{
    public function definition(): array
    {
        return [
            'reserva_id' => Reserva::factory(),
            'estado_id' => self::estadoId('recibido', 'Recibido'),
            'notas' => null,
        ];
    }

    public function enPreparacion(): static
    {
        return $this->state(fn () => ['estado_id' => self::estadoId('preparando', 'En preparación')]);
    }

    public function listo(): static
    {
        return $this->state(fn () => ['estado_id' => self::estadoId('listo', 'Listo')]);
    }

    public function entregado(): static
    {
        return $this->state(fn () => ['estado_id' => self::estadoId('entregado', 'Entregado')]);
    }

    private static function estadoId(string $codigo, string $etiqueta): int
    {
        return EstadoPedido::firstOrCreate(['codigo' => $codigo], ['etiqueta' => $etiqueta])->id;
    }
}
