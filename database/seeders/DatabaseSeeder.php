<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * Usuarios de prueba, mesas y menú se agregan en T21 y T11.
     */
    public function run(): void
    {
        $this->call([
            RolSeeder::class,
            ZonaSeeder::class,
            TurnoSeeder::class,
            DiaAtencionSeeder::class,
            EstadoReservaSeeder::class,
            EstadoPedidoSeeder::class,
            AlergenoSeeder::class,
            MetodoPagoSeeder::class,
        ]);
    }
}
