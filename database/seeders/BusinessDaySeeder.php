<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class BusinessDaySeeder extends Seeder
{
    /**
     * weekday: 0 = domingo ... 6 = sábado. Provisional: los 7 días abiertos
     * hasta que la tarjeta R1 defina qué días cierra el local.
     */
    public function run(): void
    {
        foreach (range(0, 6) as $weekday) {
            DB::table('business_days')->updateOrInsert(
                ['weekday' => $weekday],
                ['is_open' => true],
            );
        }
    }
}
