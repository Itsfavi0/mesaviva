<?php

namespace App\Support;

/**
 * Medidas de una mesa en el plano: su tamaño dibujado y dónde van sus sillas.
 *
 * Lo usan las páginas que dibujan el plano en el servidor (el inicio). La página de reservar lo dibuja en
 * el navegador con resources/js/geometria-mesa.js (lo usan el plano 2D y el mapa 3D), que repite estas mismas cuentas: si cambia una, hay que
 * cambiar la otra. Todo en metros, igual que `mesas.pos_x` y `mesas.pos_z`.
 */
class GeometriaMesa
{
    /** Las mesas se dibujan un 20 % más grandes que su medida base, para que se lean mejor. */
    public const ESCALA = 1.2;

    /** Cuánto se separa una silla del borde del tablero. */
    private const SEPARACION = 0.36;

    /**
     * Tamaño dibujado de una mesa (diámetro si es redonda, lado si es cuadrada).
     *
     * @param  array<int, float|int>  $tamanos  `salon.tamano_mesa`: medida base por capacidad
     */
    public static function lado(int $capacidad, array $tamanos): float
    {
        return ($tamanos[$capacidad] ?? 1.2) * self::ESCALA;
    }

    /**
     * Las sillas de una mesa: una por persona que admite.
     *
     * @param  array{largo: float|int, ancho: float|int}  $proporcion  `salon.proporcion_rectangular`
     * @return list<array{x: float, z: float, angulo: float}>  centro de cada silla y cuánto gira (grados)
     */
    public static function sillas(string $forma, float $x, float $z, int $capacidad, float $lado, array $proporcion): array
    {
        return $forma === 'rectangular'
            ? self::sillasRectangulares($x, $z, $capacidad, $lado, $proporcion)
            : self::sillasEnCirculo($x, $z, $capacidad, $lado);
    }

    /** @return list<array{x: float, z: float, angulo: float}> */
    private static function sillasEnCirculo(float $x, float $z, int $capacidad, float $lado): array
    {
        $distancia = $lado / 2 + self::SEPARACION;
        // Con un número par de sillas (más de 2) se giran media vuelta para que ninguna quede justo arriba.
        $desfase = ($capacidad % 2 === 0 && $capacidad > 2) ? 180 / $capacidad : 0;
        $sillas = [];

        for ($i = 0; $i < $capacidad; $i++) {
            $angulo = -90 + 360 * $i / $capacidad + $desfase;
            $radianes = deg2rad($angulo);
            $sillas[] = ['x' => $x + $distancia * cos($radianes), 'z' => $z + $distancia * sin($radianes), 'angulo' => $angulo + 90];
        }

        return $sillas;
    }

    /**
     * Una silla en cada extremo y el resto repartido en los dos lados largos (8 personas: 3 + 3 + 1 + 1).
     *
     * @return list<array{x: float, z: float, angulo: float}>
     */
    private static function sillasRectangulares(float $x, float $z, int $capacidad, float $lado, array $proporcion): array
    {
        $largo = $lado * $proporcion['largo'];
        $alto = $lado * $proporcion['ancho'];
        $extremos = $capacidad >= 4 ? 2 : 0;
        $arriba = (int) ceil(($capacidad - $extremos) / 2);
        $abajo = $capacidad - $extremos - $arriba;
        $sillas = [];

        foreach ([[$arriba, -1, 0], [$abajo, 1, 180]] as [$cantidad, $sentido, $angulo]) {
            for ($i = 0; $i < $cantidad; $i++) {
                $sillas[] = [
                    'x' => $x - $largo / 2 + $largo * ($i + 0.5) / $cantidad,
                    'z' => $z + $sentido * ($alto / 2 + self::SEPARACION),
                    'angulo' => $angulo,
                ];
            }
        }

        if ($extremos) {
            $sillas[] = ['x' => $x - $largo / 2 - self::SEPARACION, 'z' => $z, 'angulo' => 270];
            $sillas[] = ['x' => $x + $largo / 2 + self::SEPARACION, 'z' => $z, 'angulo' => 90];
        }

        return $sillas;
    }
}
