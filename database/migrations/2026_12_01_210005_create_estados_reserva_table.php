<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('estados_reserva', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 30)->unique();
            $table->string('etiqueta', 60);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('estados_reserva');
    }
};
