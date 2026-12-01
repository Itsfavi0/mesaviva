<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ZoneSeeder extends Seeder
{
    public function run(): void
    {
        DB::table('zones')->insertOrIgnore([
            ['name' => 'interior'],
            ['name' => 'terraza'],
            ['name' => 'ventana'],
        ]);
    }
}
