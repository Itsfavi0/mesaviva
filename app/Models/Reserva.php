<?php

namespace App\Models;

use Database\Factories\ReservaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Table(name: 'reservas')]
#[Fillable(['user_id', 'mesa_id', 'turno_id', 'fecha_reserva', 'personas', 'estado_id', 'notas', 'hora_llegada', 'activa'])]
class Reserva extends Model
{
    /** @use HasFactory<ReservaFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'fecha_reserva' => 'date',
            'personas' => 'integer',
            'hora_llegada' => 'datetime',
            // 1 mientras la reserva está viva; null al cancelarla o marcarla como no presentada.
            'activa' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function mesa(): BelongsTo
    {
        return $this->belongsTo(Mesa::class, 'mesa_id');
    }

    public function turno(): BelongsTo
    {
        return $this->belongsTo(Turno::class, 'turno_id');
    }

    public function estado(): BelongsTo
    {
        return $this->belongsTo(EstadoReserva::class, 'estado_id');
    }

    public function pedidos(): HasMany
    {
        return $this->hasMany(Pedido::class, 'reserva_id');
    }

    public function pagos(): HasMany
    {
        return $this->hasMany(Pago::class, 'reserva_id');
    }
}
