<?php

namespace App\Exceptions\Reservation;

use RuntimeException;
use Throwable;

/**
 * El restaurante no atiende ese día de la semana.
 */
class RestaurantClosed extends RuntimeException
{
    public function __construct(
        string $message = 'El restaurante no atiende ese día.',
        int $code = 0,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }
}
