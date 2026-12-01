<?php

namespace Database\Factories;

use App\Models\ItemPedido;
use App\Models\Pedido;
use App\Models\Plato;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ItemPedido>
 */
class ItemPedidoFactory extends Factory
{
    public function definition(): array
    {
        return [
            'pedido_id' => Pedido::factory(),
            'plato_id' => Plato::factory(),
            'cantidad' => fake()->numberBetween(1, 3),
            // Copia el precio vigente del plato, como hará OrderService::place (T15).
            'precio_unitario' => fn (array $atributos) => Plato::withTrashed()->find($atributos['plato_id'])->precio,
            'notas' => null,
        ];
    }
}
