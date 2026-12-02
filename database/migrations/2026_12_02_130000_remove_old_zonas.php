<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Retira las zonas del diseño anterior (un solo piso: interior, terraza y ventana).
 * Va en una migración y no en el seeder porque corre UNA vez en cada base: si estuviera en el
 * seeder, volver a sembrar borraría una zona «Terraza» que el administrador creara después.
 * Solo se borran las zonas que ninguna mesa usa.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('zonas')
            ->whereIn('nombre', ['interior', 'terraza', 'ventana'])
            ->whereNotIn('id', DB::table('mesas')->select('zona_id'))
            ->delete();
    }

    public function down(): void
    {
        // No se recuperan: son datos del diseño anterior y las zonas nuevas las crea ZonaSeeder.
    }
};
