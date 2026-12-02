<?php

namespace App\Exceptions\Reservation;

use App\Models\Mesa;
use RuntimeException;
use Throwable;

/**
 * El número de personas no está entre el mínimo y la capacidad de la mesa.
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

    /** Variante que dice el rango exacto de la mesa, por ejemplo «de 3 a 4 personas». */
    public static function paraMesa(Mesa $mesa): self
    {
        $minimo = $mesa->capacidadMinima();

        return new self($minimo === $mesa->capacidad
            ? "Esta mesa admite {$mesa->capacidad} persona."
            : "Esta mesa admite de {$minimo} a {$mesa->capacidad} personas.");
    }
}
