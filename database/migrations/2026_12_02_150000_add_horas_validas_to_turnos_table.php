<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Un turno termina después de empezar y nunca cruza la medianoche. El formulario ya lo valida;
 * el CHECK lo garantiza aunque alguien inserte un turno por otro camino.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE turnos ADD CONSTRAINT turnos_horas_validas CHECK (hora_fin > hora_inicio)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE turnos DROP CHECK turnos_horas_validas');
    }
};
