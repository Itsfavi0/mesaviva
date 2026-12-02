<?php

namespace App\Exceptions\Order;

use RuntimeException;
use Throwable;

/**
 * La reserva ya terminó (cancelada, no se presentó o completada): no admite pedidos de nadie,
 * ni siquiera del personal.
 */
class ReservationClosed extends RuntimeException
{
    public function __construct(
        string $message = 'Esta reserva ya no admite pedidos (está cancelada, no se presentó o ya fue pagada).',
        int $code = 0,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }
}
