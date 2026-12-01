<?php

namespace App\Models;

use Database\Factories\ItemPedidoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Table(name: 'items_pedido')]
#[Fillable(['pedido_id', 'plato_id', 'cantidad', 'precio_unitario', 'notas'])]
class ItemPedido extends Model
{
    /** @use HasFactory<ItemPedidoFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'cantidad' => 'integer',
            // Precio copiado del plato al pedir: no cambia si el plato sube de precio.
            'precio_unitario' => 'decimal:2',
        ];
    }

    public function pedido(): BelongsTo
    {
        return $this->belongsTo(Pedido::class, 'pedido_id');
    }

    /**
     * withTrashed: un plato retirado del menú (borrado lógico) debe seguir
     * apareciendo en los pedidos y tickets antiguos.
     */
    public function plato(): BelongsTo
    {
        return $this->belongsTo(Plato::class, 'plato_id')->withTrashed();
    }
}
