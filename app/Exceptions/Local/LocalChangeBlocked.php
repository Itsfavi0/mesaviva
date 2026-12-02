<?php

namespace App\Exceptions\Local;

use RuntimeException;

/**
 * Un cambio del local (mesa, turno o día) que dejaría sin sentido reservas ya hechas, o que la base no permite.
 * Lleva el nombre del campo del formulario al que pertenece el aviso, para mostrarlo junto a él.
 */
class LocalChangeBlocked extends RuntimeException
{
    public function __construct(public readonly string $campo, string $message)
    {
        parent::__construct($message);
    }
}
