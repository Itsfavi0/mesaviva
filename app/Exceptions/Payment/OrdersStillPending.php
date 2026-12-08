<?php

namespace App\Exceptions\Payment;

use RuntimeException;
use Throwable;

/**
 * Una ronda todavía no se entregó: si se cobrara ahora, la cocina seguiría preparando un plato ya pagado
 * o el cliente pagaría algo que no recibió. Primero se entrega (o se habla con cocina), después se cobra.
 */
class OrdersStillPending extends RuntimeException
{
    public function __construct(
        string $message = 'Hay una ronda que todavía no se entregó. Entrégala desde la cocina antes de cobrar.',
        int $code = 0,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }
}
