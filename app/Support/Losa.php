<?php

namespace App\Support;

/**
 * Dónde puede ir una mesa del piso 2. El piso 2 no cubre todo el salón: su losa tiene el contorno de
 * `config/salon.php` (`pisos.2.losa`), y lo que queda fuera es el hueco abierto sobre el salón principal. La
 * escalera también ocupa su lugar. Una mesa del piso 2 fuera de la losa o dentro de la escalera quedaría
 * flotando en el mapa 3D.
 */
class Losa
{
    /** ¿El punto (x, z), en metros, cae sobre la losa y fuera de la escalera? */
    public static function admite(float $x, float $z): bool
    {
        return self::dentroDelContorno(config('salon.pisos.2.losa', []), $x, $z) && ! self::enLaEscalera($x, $z);
    }

    /**
     * ¿El punto cae dentro del polígono? Se cuenta cuántos lados cruza una línea hacia la derecha: impar = adentro.
     * Un punto justo sobre el borde puede salir de un lado u otro; las mesas no van pegadas al borde.
     *
     * @param  array<int, array{0: float|int, 1: float|int}>  $contorno
     */
    public static function dentroDelContorno(array $contorno, float $x, float $z): bool
    {
        $adentro = false;

        for ($i = 0, $j = count($contorno) - 1; $i < count($contorno); $j = $i++) {
            [$xi, $zi] = $contorno[$i];
            [$xj, $zj] = $contorno[$j];

            if (($zi > $z) !== ($zj > $z) && $x < ($xj - $xi) * ($z - $zi) / ($zj - $zi) + $xi) {
                $adentro = ! $adentro;
            }
        }

        return $adentro;
    }

    public static function enLaEscalera(float $x, float $z): bool
    {
        $escalera = config('salon.pisos.2.escalera');

        return $escalera
            && $x >= $escalera['x'] && $x <= $escalera['x'] + $escalera['ancho']
            && $z >= $escalera['z'] && $z <= $escalera['z'] + $escalera['largo'];
    }
}
