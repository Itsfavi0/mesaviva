<?php

namespace App\Exceptions\Reservation;

use RuntimeException;
use Throwable;

/**
 * La mesa ya tiene una reserva activa en esa fecha y turno.
 */
class TableAlreadyBooked extends RuntimeException
{
    public function __construct(
        string $message = 'Esa mesa ya está reservada en ese turno. Elige otra mesa u otro turno.',
        int $code = 0,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }
}
