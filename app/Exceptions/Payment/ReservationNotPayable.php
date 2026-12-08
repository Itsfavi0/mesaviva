<?php

namespace App\Exceptions\Payment;

use RuntimeException;
use Throwable;

/**
 * Solo se cobra una reserva `sentada`. Una confirmada todavía no llegó, una cancelada o «no se presentó»
 * no consumió nada, y una completada ya pagó (así no se cobra dos veces).
 */
class ReservationNotPayable extends RuntimeException
{
    public function __construct(
        string $message = 'Solo se cobra una reserva sentada (esta todavía no llegó, se canceló o ya está pagada).',
        int $code = 0,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }
}
