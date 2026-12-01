<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Table(name: 'estados_pedido', timestamps: false)]
#[Fillable(['codigo', 'etiqueta'])]
class EstadoPedido extends Model
{
    public function pedidos(): HasMany
    {
        return $this->hasMany(Pedido::class, 'estado_id');
    }
}
