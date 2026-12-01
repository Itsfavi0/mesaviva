<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class OrderStatusSeeder extends Seeder
{
    public function run(): void
    {
        DB::table('order_statuses')->upsert([
            ['code' => 'received', 'label' => 'Recibido'],
            ['code' => 'preparing', 'label' => 'En preparación'],
            ['code' => 'ready', 'label' => 'Listo'],
            ['code' => 'delivered', 'label' => 'Entregado'],
        ], ['code'], ['label']);
    }
}
