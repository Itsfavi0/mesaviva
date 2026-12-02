<?php

namespace App\Exceptions\Reservation;

use RuntimeException;
use Throwable;

/**
 * El número de personas es 0 o supera la capacidad de la mesa.
 */
class InvalidPartySize extends RuntimeException
{
    public function __construct(
        string $message = 'El número de personas no es válido para esta mesa.',
        int $code = 0,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }
}
