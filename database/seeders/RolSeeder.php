<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class RolSeeder extends Seeder
{
    public function run(): void
    {
        DB::table('roles')->upsert([
            ['codigo' => 'cliente', 'etiqueta' => 'Cliente'],
            ['codigo' => 'personal', 'etiqueta' => 'Personal'],
            ['codigo' => 'administrador', 'etiqueta' => 'Administrador'],
        ], ['codigo'], ['etiqueta']);
    }
}
