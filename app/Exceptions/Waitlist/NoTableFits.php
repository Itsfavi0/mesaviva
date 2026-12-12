<?php

namespace App\Exceptions\Waitlist;

use RuntimeException;
use Throwable;

/**
 * Ninguna mesa activa del restaurante admite a un grupo de ese tamaño: esperar no serviría.
 */
class NoTableFits extends RuntimeException
{
    public function __construct(
        string $message = 'Ninguna mesa del restaurante admite a un grupo de ese tamaño.',
        int $code = 0,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }
}
