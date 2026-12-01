<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // dia_semana: 0 = domingo ... 6 = sábado (igual que Carbon::dayOfWeek).
        Schema::create('dias_atencion', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('dia_semana')->unique();
            $table->boolean('abierto')->default(true);
        });

        DB::statement('ALTER TABLE dias_atencion ADD CONSTRAINT dias_atencion_dia_semana_rango CHECK (dia_semana BETWEEN 0 AND 6)');
    }

    public function down(): void
    {
        Schema::dropIfExists('dias_atencion');
    }
};
