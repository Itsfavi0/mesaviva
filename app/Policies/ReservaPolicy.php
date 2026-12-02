<?php

namespace App\Policies;

use App\Models\Reserva;
use App\Models\User;

/**
 * Quién puede hacer qué con una reserva. Laravel la encuentra sola por su nombre
 * (modelo Reserva + «Policy»).
 */
class ReservaPolicy
{
    /** Cancelar: la persona que hizo la reserva o un administrador. */
    public function cancel(User $user, Reserva $reserva): bool
    {
        return $user->id === $reserva->user_id
            || $user->rol?->codigo === 'administrador';
    }
}
