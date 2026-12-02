<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Un cliente no puede tener dos reservas activas en la misma fecha y turno (decisión de Favio, 2026-12-02).
 * Misma idea que `reservas_sin_choques_unique`: `activa` vale 1 mientras la reserva está viva y NULL al
 * cancelarla, y MySQL permite varios NULL, así que cancelar libera al cliente. Con el índice, la base lo
 * garantiza incluso si dos peticiones llegan a la vez y el servicio no alcanza a verlo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservas', function (Blueprint $table) {
            $table->unique(['user_id', 'fecha_reserva', 'turno_id', 'activa'], 'reservas_un_cliente_por_turno_unique');
        });
    }

    public function down(): void
    {
        Schema::table('reservas', function (Blueprint $table) {
            // Al crear el índice único (que empieza por user_id), MySQL dejó de necesitar el índice propio de
            // la clave foránea y lo usa a él. Antes de borrarlo hay que dejarle a la clave foránea uno normal.
            $table->index('user_id', 'reservas_user_id_index');
            $table->dropUnique('reservas_un_cliente_por_turno_unique');
        });
    }
};
