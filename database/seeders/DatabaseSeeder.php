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
            RoleSeeder::class,
            ZoneSeeder::class,
            ShiftSeeder::class,
            BusinessDaySeeder::class,
            ReservationStatusSeeder::class,
            OrderStatusSeeder::class,
            AllergenSeeder::class,
            PaymentMethodSeeder::class,
        ]);
    }
}
