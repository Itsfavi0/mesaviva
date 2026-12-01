<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Table(name: 'estados_reserva', timestamps: false)]
#[Fillable(['codigo', 'etiqueta'])]
class EstadoReserva extends Model
{
    public function reservas(): HasMany
    {
        return $this->hasMany(Reserva::class, 'estado_id');
    }
}
