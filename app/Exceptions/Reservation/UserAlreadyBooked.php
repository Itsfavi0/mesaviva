<?php

namespace App\Exceptions\Reservation;

use RuntimeException;
use Throwable;

/**
 * El cliente ya tiene una reserva activa en esa fecha y turno (una sola por cliente, fecha y turno).
 */
class UserAlreadyBooked extends RuntimeException
{
    public function __construct(
        string $message = 'Ya tienes una reserva en ese turno. Cancélala si quieres cambiar de mesa.',
        int $code = 0,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }
}
