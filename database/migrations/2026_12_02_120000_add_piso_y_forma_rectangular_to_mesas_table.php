<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El local tiene dos pisos y mesas rectangulares (las de 8: mesa del chef y salón privado).
 * Las reservas, el índice único y los turnos no cambian: una mesa se reserva igual en cualquier piso.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mesas', function (Blueprint $table) {
            $table->unsignedTinyInteger('piso')->default(1)->after('numero');
        });

        DB::statement('ALTER TABLE mesas ADD CONSTRAINT mesas_piso_valido CHECK (piso IN (1, 2))');

        DB::statement('ALTER TABLE mesas DROP CHECK mesas_forma_valida');
        DB::statement("ALTER TABLE mesas ADD CONSTRAINT mesas_forma_valida CHECK (forma IN ('redonda', 'cuadrada', 'rectangular'))");
    }

    public function down(): void
    {
        // Una mesa rectangular no cabe en la restricción anterior: pasa a cuadrada.
        DB::table('mesas')->where('forma', 'rectangular')->update(['forma' => 'cuadrada']);

        DB::statement('ALTER TABLE mesas DROP CHECK mesas_forma_valida');
        DB::statement("ALTER TABLE mesas ADD CONSTRAINT mesas_forma_valida CHECK (forma IN ('redonda', 'cuadrada'))");

        // La restricción se quita antes de la columna: MySQL no deja borrar una columna que una restricción usa.
        DB::statement('ALTER TABLE mesas DROP CHECK mesas_piso_valido');

        Schema::table('mesas', function (Blueprint $table) {
            $table->dropColumn('piso');
        });
    }
};
