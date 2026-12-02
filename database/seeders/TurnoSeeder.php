<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class TurnoSeeder extends Seeder
{
    /**
     * Turnos provisionales de 90 minutos (19:00, 20:30 y 22:00).
     * El equipo los redefine en la tarjeta R1; el administrador puede editarlos después (T13).
     *
     * Solo siembra si todavía no hay ningún turno: una vez que el administrador los edita (hora, nombre o
     * si están activos), volver a sembrar no debe deshacer sus cambios ni crear turnos duplicados.
     */
    public function run(): void
    {
        if (DB::table('turnos')->exists()) {
            return;
        }

        DB::table('turnos')->insert([
            ['nombre' => 'Primer turno', 'hora_inicio' => '19:00:00', 'hora_fin' => '20:30:00', 'activo' => true],
            ['nombre' => 'Segundo turno', 'hora_inicio' => '20:30:00', 'hora_fin' => '22:00:00', 'activo' => true],
            ['nombre' => 'Tercer turno', 'hora_inicio' => '22:00:00', 'hora_fin' => '23:30:00', 'activo' => true],
        ]);
    }
}
