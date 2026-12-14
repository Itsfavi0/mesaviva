<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Deja el sistema listo para la demostración con un solo comando:
 *
 *     php artisan migrate:fresh --seeder=DemoSeeder
 *
 * (o, sobre una base que ya existe, `php artisan db:seed --class=DemoSeeder`).
 *
 * Hace cinco cosas, en este orden:
 *  1. DatabaseSeeder: roles, estados, métodos de pago, zonas, turnos, días de atención, alérgenos y la carta de 30 platos con sus fotos;
 *  2. MesaSeeder: las 19 mesas de los dos pisos;
 *  3. UsuariosDemoSeeder: un administrador, un personal y cuatro clientes en situaciones distintas, con reservas con las fechas de HOY;
 *  4. EsperaDemoSeeder: un turno lleno (clientes `lleno01@…`) para demostrar la lista de espera;
 *  5. ReservasDemoSeeder: reservas de hoy, de los próximos días y de los últimos (clientes `cliente01@…` a `cliente30@…`) para que el mapa y el reporte no se vean vacíos. Va después del 4 para no vaciar el turno lleno.
 *
 * Se puede repetir: no duplica nada, no toca las mesas si el local ya tiene (lo que el administrador cambió se queda) y rearma los
 * escenarios de las cuentas con las fechas del día. Las cuentas tienen una clave conocida, así que el paso 3 se niega a correr en producción (los pasos 1 y 2 sí: son datos del
 * local). En producción se usa `DatabaseSeeder` y `MesaSeeder`, no este.
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            DatabaseSeeder::class,
            MesaSeeder::class,
            UsuariosDemoSeeder::class,
            EsperaDemoSeeder::class,
            ReservasDemoSeeder::class,
        ]);
    }
}
