<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ZonaSeeder extends Seeder
{
    /** Zonas del local de dos pisos. El piso no va aquí: es una columna de `mesas`. */
    private const ZONAS = ['Salón', 'Ventanal', 'Barra', 'Mezzanine', 'Salón privado'];

    /** Zonas del diseño anterior (un solo piso). */
    private const ZONAS_ANTERIORES = ['interior', 'terraza', 'ventana'];

    public function run(): void
    {
        DB::table('zonas')->insertOrIgnore(array_map(fn (string $nombre) => ['nombre' => $nombre], self::ZONAS));

        // Retira las zonas del diseño anterior, pero solo las que ninguna mesa usa: así se puede
        // volver a sembrar una base que ya existía sin dejar zonas viejas ni romper una mesa.
        DB::table('zonas')
            ->whereIn('nombre', self::ZONAS_ANTERIORES)
            ->whereNotIn('id', DB::table('mesas')->select('zona_id'))
            ->delete();
    }
}
