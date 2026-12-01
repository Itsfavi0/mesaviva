<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class TurnoSeeder extends Seeder
{
    /**
     * Turnos provisionales de 90 minutos (19:00, 20:30 y 22:00).
     * El equipo los redefine en la tarjeta R1; el administrador puede editarlos después (T13).
     */
    public function run(): void
    {
        $turnos = [
            ['nombre' => 'Primer turno', 'hora_inicio' => '19:00:00', 'hora_fin' => '20:30:00'],
            ['nombre' => 'Segundo turno', 'hora_inicio' => '20:30:00', 'hora_fin' => '22:00:00'],
            ['nombre' => 'Tercer turno', 'hora_inicio' => '22:00:00', 'hora_fin' => '23:30:00'],
        ];

        foreach ($turnos as $turno) {
            DB::table('turnos')->updateOrInsert(
                ['nombre' => $turno['nombre']],
                ['hora_inicio' => $turno['hora_inicio'], 'hora_fin' => $turno['hora_fin'], 'activo' => true],
            );
        }
    }
}
