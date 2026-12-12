<?php

namespace App\Policies;

use App\Models\ListaEspera;
use App\Models\User;

/**
 * Quién puede hacer qué con una espera. Laravel la encuentra sola por su nombre (modelo ListaEspera + «Policy»).
 */
class ListaEsperaPolicy
{
    /** Salir de la lista: solo quien se anotó. */
    public function leave(User $user, ListaEspera $espera): bool
    {
        return $user->id === $espera->user_id;
    }
}
