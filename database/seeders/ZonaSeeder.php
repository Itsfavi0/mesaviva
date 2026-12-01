<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ZonaSeeder extends Seeder
{
    public function run(): void
    {
        DB::table('zonas')->insertOrIgnore([
            ['nombre' => 'interior'],
            ['nombre' => 'terraza'],
            ['nombre' => 'ventana'],
        ]);
    }
}
