<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class AlergenoSeeder extends Seeder
{
    public function run(): void
    {
        DB::table('alergenos')->insertOrIgnore([
            ['nombre' => 'maní'],
            ['nombre' => 'frutos secos'],
            ['nombre' => 'gluten'],
            ['nombre' => 'lácteos'],
            ['nombre' => 'huevo'],
            ['nombre' => 'pescado'],
            ['nombre' => 'mariscos'],
            ['nombre' => 'soya'],
        ]);
    }
}
