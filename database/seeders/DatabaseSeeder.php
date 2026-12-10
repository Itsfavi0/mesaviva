<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * Solo datos de referencia (roles, estados, zonas, turnos, días, alérgenos, métodos de pago y la carta). Las mesas
     * (MesaSeeder) y las cuentas de demostración (UsuariosDemoSeeder) van aparte: las pruebas parten sin mesas ni
     * usuarios. Para la demostración completa, `DemoSeeder`.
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
