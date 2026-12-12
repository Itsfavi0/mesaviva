<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * La lista de espera de un turno lleno: un cliente que no encontró mesa para su grupo en una fecha y turno y pide
 * que le avisen si se libera una. Estados guardados: esperando, avisada, atendida y cancelada.
 *
 * `activa` vale 1 mientras la espera vive (esperando o avisada) y NULL cuando se cierra (atendida o cancelada), igual
 * que en `reservas`: MySQL permite varios NULL en un índice único, así que el cliente puede volver a anotarse.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lista_espera', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users');
            $table->foreignId('turno_id')->constrained('turnos');
            $table->date('fecha_reserva');
            $table->unsignedTinyInteger('personas');
            $table->string('estado', 20)->default('esperando');
            $table->timestamp('avisada_en')->nullable();
            $table->unsignedTinyInteger('activa')->nullable()->default(1);
            $table->timestamps();

            // Una sola espera viva por cliente, fecha y turno.
            $table->unique(['user_id', 'fecha_reserva', 'turno_id', 'activa'], 'lista_espera_una_viva_unique');
            $table->index(['fecha_reserva', 'turno_id', 'estado']);
        });

        DB::statement("ALTER TABLE lista_espera ADD CONSTRAINT lista_espera_estado_valido CHECK (estado IN ('esperando', 'avisada', 'atendida', 'cancelada'))");
        DB::statement('ALTER TABLE lista_espera ADD CONSTRAINT lista_espera_personas_rango CHECK (personas BETWEEN 1 AND 8)');
        DB::statement('ALTER TABLE lista_espera ADD CONSTRAINT lista_espera_activa_valida CHECK (activa IS NULL OR activa = 1)');
    }

    public function down(): void
    {
        Schema::dropIfExists('lista_espera');
    }
};
