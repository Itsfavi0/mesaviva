<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PaymentMethodSeeder extends Seeder
{
    public function run(): void
    {
        DB::table('payment_methods')->upsert([
            ['code' => 'efectivo', 'label' => 'Efectivo'],
            ['code' => 'tarjeta', 'label' => 'Tarjeta'],
            ['code' => 'billetera', 'label' => 'Billetera digital'],
        ], ['code'], ['label']);
    }
}
