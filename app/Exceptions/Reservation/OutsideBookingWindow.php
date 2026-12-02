<?php

namespace App\Exceptions\Reservation;

use RuntimeException;
use Throwable;

/**
 * La fecha ya pasó, el turno ya empezó o está más allá de los días permitidos.
 */
class OutsideBookingWindow extends RuntimeException
{
    public function __construct(
        string $message = 'No se puede reservar para esa fecha y turno.',
        int $code = 0,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }
}
