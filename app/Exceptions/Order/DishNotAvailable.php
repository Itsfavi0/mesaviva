<?php

namespace App\Exceptions\Order;

use RuntimeException;
use Throwable;

/**
 * Un plato del pedido no existe, fue retirado de la carta o está marcado como no disponible.
 */
class DishNotAvailable extends RuntimeException
{
    public function __construct(
        string $message = 'Uno de los platos ya no está disponible.',
        int $code = 0,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }

    /** Variante que dice cuál plato es, por ejemplo «El plato «Lomo saltado» ya no está disponible.». */
    public static function llamado(string $nombre): self
    {
        return new self("El plato «{$nombre}» ya no está disponible.");
    }
}
