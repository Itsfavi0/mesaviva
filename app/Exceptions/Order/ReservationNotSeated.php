<?php

namespace App\Exceptions\Order;

use RuntimeException;
use Throwable;

/**
 * Un cliente intentó pedir, pero su reserva todavía no está en «sentada».
 * El personal sí puede pedir antes de que los comensales se sienten.
 */
class ReservationNotSeated extends RuntimeException
{
    public function __construct(
        string $message = 'Solo se puede pedir cuando los comensales ya están sentados.',
        int $code = 0,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }
}
