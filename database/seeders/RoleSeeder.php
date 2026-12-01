<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        DB::table('roles')->upsert([
            ['code' => 'cliente', 'label' => 'Cliente'],
            ['code' => 'personal', 'label' => 'Personal'],
            ['code' => 'administrador', 'label' => 'Administrador'],
        ], ['code'], ['label']);
    }
}
