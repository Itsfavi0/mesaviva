<?php

namespace App\Exceptions\Order;

use RuntimeException;
use Throwable;

/**
 * El pedido no puede pasar al siguiente estado: ya está entregado, o alguien más lo avanzó
 * mientras esta pantalla seguía mostrando el estado anterior.
 */
class InvalidOrderTransition extends RuntimeException
{
    public function __construct(
        string $message = 'Este pedido no puede avanzar de estado.',
        int $code = 0,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }

    public static function yaEntregado(): self
    {
        return new self('Este pedido ya está entregado: no hay un estado siguiente.');
    }

    /** Otra persona (u otra pantalla de cocina) lo avanzó antes. */
    public static function yaCambio(): self
    {
        return new self('El estado de este pedido ya cambió (alguien más lo avanzó). Actualiza la pantalla.');
    }
}
