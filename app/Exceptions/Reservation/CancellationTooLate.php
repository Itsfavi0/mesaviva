<?php

namespace App\Exceptions\Reservation;

use RuntimeException;
use Throwable;

/**
 * Faltan menos de 2 horas para el turno, o la reserva ya no está confirmada.
 */
class CancellationTooLate extends RuntimeException
{
    public function __construct(
        string $message = 'Esta reserva ya no se puede cancelar.',
        int $code = 0,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }
}
