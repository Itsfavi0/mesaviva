<?php

namespace App\Exceptions\Reservation;

use RuntimeException;
use Throwable;

/**
 * El cliente ya tiene el máximo de reservas pendientes (`config('mesaviva.max_reservas_activas')`). Sin este tope, una
 * sola cuenta puede apartar casi todas las mesas de un mes (3 turnos × 30 días) y dejar el restaurante «lleno» para
 * los demás clientes.
 */
class TooManyActiveReservations extends RuntimeException
{
    public function __construct(
        int $maximo = 0,
        int $code = 0,
        ?Throwable $previous = null,
    ) {
        $maximo = $maximo ?: (int) config('mesaviva.max_reservas_activas');

        parent::__construct(
            "Ya tienes {$maximo} ".($maximo === 1 ? 'reserva pendiente' : 'reservas pendientes').', que es el máximo. '
            .'Cancela una o espera a que pase para reservar otra.',
            $code,
            $previous,
        );
    }
}
