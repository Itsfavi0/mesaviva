<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class MetodoPagoSeeder extends Seeder
{
    public function run(): void
    {
        DB::table('metodos_pago')->upsert([
            ['codigo' => 'efectivo', 'etiqueta' => 'Efectivo'],
            ['codigo' => 'tarjeta', 'etiqueta' => 'Tarjeta'],
            ['codigo' => 'billetera', 'etiqueta' => 'Billetera digital'],
        ], ['codigo'], ['etiqueta']);
    }
}
