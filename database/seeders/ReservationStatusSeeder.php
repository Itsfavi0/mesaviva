<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ReservationStatusSeeder extends Seeder
{
    public function run(): void
    {
        DB::table('reservation_statuses')->upsert([
            ['code' => 'confirmed', 'label' => 'Confirmada'],
            ['code' => 'seated', 'label' => 'Sentada'],
            ['code' => 'completed', 'label' => 'Completada'],
            ['code' => 'cancelled', 'label' => 'Cancelada'],
            ['code' => 'no_show', 'label' => 'No se presentó'],
        ], ['code'], ['label']);
    }
}
