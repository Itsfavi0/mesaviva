<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DiaAtencionSeeder extends Seeder
{
    /**
     * dia_semana: 0 = domingo ... 6 = sábado. Provisional: los 7 días abiertos
     * hasta que la tarjeta R1 defina qué días cierra el local.
     */
    public function run(): void
    {
        foreach (range(0, 6) as $diaSemana) {
            DB::table('dias_atencion')->updateOrInsert(
                ['dia_semana' => $diaSemana],
                ['abierto' => true],
            );
        }
    }
}
