<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class EstadoReservaSeeder extends Seeder
{
    public function run(): void
    {
        DB::table('estados_reserva')->upsert([
            ['codigo' => 'confirmada', 'etiqueta' => 'Confirmada'],
            ['codigo' => 'sentada', 'etiqueta' => 'Sentada'],
            ['codigo' => 'completada', 'etiqueta' => 'Completada'],
            ['codigo' => 'cancelada', 'etiqueta' => 'Cancelada'],
            ['codigo' => 'no_presentado', 'etiqueta' => 'No se presentó'],
        ], ['codigo'], ['etiqueta']);
    }
}
