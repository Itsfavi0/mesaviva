<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ZonaSeeder extends Seeder
{
    /** Zonas del local de dos pisos. El piso no va aquí: es una columna de `mesas`. */
    private const ZONAS = ['Salón', 'Ventanal', 'Barra', 'Mezzanine', 'Salón privado'];

    public function run(): void
    {
        // insertOrIgnore agrega las que faltan y no toca las que ya existen: se puede sembrar varias veces.
        // Las zonas del diseño anterior las retira la migración `remove_old_zonas`, una sola vez.
        DB::table('zonas')->insertOrIgnore(array_map(fn (string $nombre) => ['nombre' => $nombre], self::ZONAS));
    }
}
