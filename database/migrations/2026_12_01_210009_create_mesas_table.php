<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // pos_x y pos_z están en metros: origen en la esquina superior izquierda del salón,
        // x crece hacia la derecha y z hacia abajo (convención de la tarjeta R4).
        Schema::create('mesas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('zona_id')->constrained('zonas');
            $table->unsignedSmallInteger('numero')->unique();
            $table->unsignedTinyInteger('capacidad');
            $table->decimal('pos_x', 6, 2);
            $table->decimal('pos_z', 6, 2);
            $table->string('forma', 20)->default('cuadrada');
            $table->boolean('activa')->default(true);
            $table->timestamps();
        });

        DB::statement('ALTER TABLE mesas ADD CONSTRAINT mesas_capacidad_rango CHECK (capacidad BETWEEN 1 AND 8)');
        DB::statement("ALTER TABLE mesas ADD CONSTRAINT mesas_forma_valida CHECK (forma IN ('redonda', 'cuadrada'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('mesas');
    }
};
