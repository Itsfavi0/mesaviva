<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class AllergenSeeder extends Seeder
{
    public function run(): void
    {
        DB::table('allergens')->insertOrIgnore([
            ['name' => 'maní'],
            ['name' => 'frutos secos'],
            ['name' => 'gluten'],
            ['name' => 'lácteos'],
            ['name' => 'huevo'],
            ['name' => 'pescado'],
            ['name' => 'mariscos'],
            ['name' => 'soya'],
        ]);
    }
}
