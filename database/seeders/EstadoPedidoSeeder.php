<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class EstadoPedidoSeeder extends Seeder
{
    public function run(): void
    {
        DB::table('estados_pedido')->upsert([
            ['codigo' => 'recibido', 'etiqueta' => 'Recibido'],
            ['codigo' => 'preparando', 'etiqueta' => 'En preparación'],
            ['codigo' => 'listo', 'etiqueta' => 'Listo'],
            ['codigo' => 'entregado', 'etiqueta' => 'Entregado'],
        ], ['codigo'], ['etiqueta']);
    }
}
