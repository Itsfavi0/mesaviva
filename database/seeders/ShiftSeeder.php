<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ShiftSeeder extends Seeder
{
    /**
     * Turnos provisionales de 90 minutos (19:00, 20:30 y 22:00).
     * El equipo los redefine en la tarjeta R1; el administrador puede editarlos después (T13).
     */
    public function run(): void
    {
        $shifts = [
            ['name' => 'Primer turno', 'starts_at' => '19:00:00', 'ends_at' => '20:30:00'],
            ['name' => 'Segundo turno', 'starts_at' => '20:30:00', 'ends_at' => '22:00:00'],
            ['name' => 'Tercer turno', 'starts_at' => '22:00:00', 'ends_at' => '23:30:00'],
        ];

        foreach ($shifts as $shift) {
            DB::table('shifts')->updateOrInsert(
                ['name' => $shift['name']],
                ['starts_at' => $shift['starts_at'], 'ends_at' => $shift['ends_at'], 'is_active' => true],
            );
        }
    }
}
