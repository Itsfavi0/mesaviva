<?php

namespace Database\Seeders;

use App\Models\Mesa;
use App\Models\Zona;
use Illuminate\Database\Seeder;

/**
 * Las 19 mesas del local de dos pisos (el plano de R4, de `docs/Nota - Dos pisos y plano del local.md`):
 * 11 en el piso 1 y 8 en el piso 2, con 5 mesas de 2, 10 de 4, 2 de 6 y 2 de 8 (78 comensales).
 *
 *     php artisan db:seed --class=MesaSeeder
 *
 * Se puede correr cuantas veces se quiera, pero **solo siembra si el local todavía no tiene ninguna mesa** (como
 * `MenuSeeder` con los platos). Así no deshace nada de lo que el administrador hizo desde el panel: ni una mesa que
 * movió o cambió, ni una que borró a propósito, ni una que renumeró (con otro criterio, la mesa 1 renumerada a 25 se
 * volvería a crear encima de la nueva).
 *
 * Las posiciones están en metros desde la esquina superior izquierda del salón (config/salon.php). Las mesas
 * del piso 2 caen sobre la losa del mezzanine y fuera de la escalera (App\Support\Losa); lo comprueba DemoSeederTest.
 *
 * No está en DatabaseSeeder a propósito: las pruebas parten sin mesas y crean las suyas. Se usa con DemoSeeder
 * (demostración) o suelto (un local real).
 */
class MesaSeeder extends Seeder
{
    /** @var list<array{0: int, 1: int, 2: string, 3: int, 4: string, 5: float, 6: float}> número, piso, zona, capacidad, forma, x, z */
    private const MESAS = [
        // Piso 1: salón principal.
        [1, 1, 'Barra', 4, 'redonda', 10.5, 4.5],
        [2, 1, 'Salón', 4, 'redonda', 16.5, 4.5],
        [3, 1, 'Ventanal', 6, 'redonda', 22.5, 4.5],
        [4, 1, 'Ventanal', 2, 'redonda', 4.0, 9.0],
        [5, 1, 'Salón', 4, 'redonda', 10.0, 9.0],
        [6, 1, 'Salón', 8, 'rectangular', 16.5, 9.0], // la mesa del chef
        [7, 1, 'Ventanal', 4, 'redonda', 22.0, 9.0],
        [8, 1, 'Salón', 4, 'redonda', 4.0, 14.0],
        [9, 1, 'Salón', 2, 'redonda', 10.0, 14.2],
        [10, 1, 'Salón', 4, 'redonda', 16.0, 14.0],
        [11, 1, 'Ventanal', 2, 'redonda', 21.0, 14.4],
        // Piso 2: mezzanine y salón privado.
        [12, 2, 'Ventanal', 4, 'redonda', 3.0, 2.5],
        [13, 2, 'Mezzanine', 2, 'redonda', 7.5, 2.5],
        [14, 2, 'Mezzanine', 4, 'redonda', 12.0, 2.5],
        [15, 2, 'Salón privado', 8, 'rectangular', 22.0, 4.6],
        [16, 2, 'Ventanal', 2, 'redonda', 3.0, 6.6],
        [17, 2, 'Mezzanine', 6, 'redonda', 7.5, 6.6],
        [18, 2, 'Mezzanine', 4, 'redonda', 12.0, 6.6],
        [19, 2, 'Mezzanine', 4, 'redonda', 15.8, 4.6],
    ];

    public function run(): void
    {
        // Un local que ya tiene mesas es del administrador: no se toca.
        if (Mesa::query()->exists()) {
            return;
        }

        // Las zonas hacen falta antes que las mesas (se pueden sembrar varias veces sin pisar nada).
        $this->callSilent(ZonaSeeder::class);

        $zonas = Zona::pluck('id', 'nombre');

        foreach (self::MESAS as [$numero, $piso, $zona, $capacidad, $forma, $x, $z]) {
            Mesa::create(['zona_id' => $zonas[$zona], 'numero' => $numero, 'piso' => $piso, 'capacidad' => $capacidad, 'forma' => $forma, 'pos_x' => $x, 'pos_z' => $z, 'activa' => true]);
        }
    }
}
