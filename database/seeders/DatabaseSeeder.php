<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * Los usuarios de prueba y las mesas se agregan en T21.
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
            MenuSeeder::class,   // después de AlergenoSeeder: los platos apuntan a los alérgenos
        ]);
    }
}
