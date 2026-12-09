<?php

namespace App\Exceptions\Payment;

use RuntimeException;
use Throwable;

/**
 * El total de la cuenta cambió entre que el administrador lo vio y pulsó «Cobrar» (por ejemplo, la cocina
 * entregó una ronda más). No se cobra una cifra que nadie vio: se vuelve al ticket con el total nuevo.
 */
class TicketChanged extends RuntimeException
{
    public function __construct(
        string $message = 'La cuenta cambió mientras la mirabas. Revisa el nuevo total y vuelve a cobrar.',
        int $code = 0,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }
}
