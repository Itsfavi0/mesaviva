<?php

namespace App\Exceptions\Waitlist;

use RuntimeException;
use Throwable;

/**
 * El cliente ya tiene una espera viva en esa fecha y turno (una sola por cliente, fecha y turno).
 */
class AlreadyOnWaitlist extends RuntimeException
{
    public function __construct(
        string $message = 'Ya estás en la lista de espera de ese turno.',
        int $code = 0,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }
}
