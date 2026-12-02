<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DiaAtencionSeeder extends Seeder
{
    /**
     * dia_semana: 0 = domingo ... 6 = sábado. Provisional: los 7 días abiertos
     * hasta que la tarjeta R1 defina qué días cierra el local.
     *
     * `insertOrIgnore` agrega los días que faltan y no toca los que ya existen: si el administrador cerró
     * los lunes (T13), volver a sembrar no los vuelve a abrir.
     */
    public function run(): void
    {
        DB::table('dias_atencion')->insertOrIgnore(
            array_map(fn (int $dia) => ['dia_semana' => $dia, 'abierto' => true], range(0, 6)),
        );
    }
}
