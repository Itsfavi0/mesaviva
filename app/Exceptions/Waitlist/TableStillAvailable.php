<?php

namespace App\Exceptions\Waitlist;

use RuntimeException;
use Throwable;

/**
 * Todavía hay una mesa libre para el grupo en ese turno: no hace falta esperar, se puede reservar.
 */
class TableStillAvailable extends RuntimeException
{
    public function __construct(
        string $message = 'Todavía hay mesas libres para tu grupo en ese turno: reserva una.',
        int $code = 0,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }
}
