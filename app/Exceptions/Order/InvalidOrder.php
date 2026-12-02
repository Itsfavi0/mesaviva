<?php

namespace App\Exceptions\Order;

use RuntimeException;
use Throwable;

/**
 * El pedido en sí está mal armado: sin platos, con una cantidad fuera de rango o con una nota demasiado larga.
 */
class InvalidOrder extends RuntimeException
{
    public function __construct(
        string $message = 'El pedido no es válido.',
        int $code = 0,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }
}
