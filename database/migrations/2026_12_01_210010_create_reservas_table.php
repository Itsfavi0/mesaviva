<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reservas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users');
            $table->foreignId('mesa_id')->constrained('mesas');
            $table->foreignId('turno_id')->constrained('turnos');
            $table->date('fecha_reserva');
            $table->unsignedTinyInteger('personas');
            $table->foreignId('estado_id')->constrained('estados_reserva');
            $table->text('notas')->nullable();
            $table->timestamp('hora_llegada')->nullable();
            // 1 mientras la reserva está viva; NULL al cancelarla o marcarla como no presentada.
            // MySQL permite varios NULL en un índice único, así que la mesa vuelve a quedar libre.
            $table->unsignedTinyInteger('activa')->nullable()->default(1);
            $table->timestamps();

            // Garantiza «sin choques»: una sola reserva activa por mesa, fecha y turno.
            $table->unique(['mesa_id', 'fecha_reserva', 'turno_id', 'activa'], 'reservas_sin_choques_unique');
            $table->index(['fecha_reserva', 'turno_id']);
        });

        DB::statement('ALTER TABLE reservas ADD CONSTRAINT reservas_personas_rango CHECK (personas BETWEEN 1 AND 8)');
        DB::statement('ALTER TABLE reservas ADD CONSTRAINT reservas_activa_valida CHECK (activa IS NULL OR activa = 1)');
    }

    public function down(): void
    {
        Schema::dropIfExists('reservas');
    }
};
