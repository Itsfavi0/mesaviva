<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Todo pedido nace de una reserva: reserva_id es obligatorio.
        Schema::create('pedidos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reserva_id')->constrained('reservas');
            $table->foreignId('estado_id')->constrained('estados_pedido');
            $table->text('notas')->nullable();
            $table->timestamps();

            $table->index(['estado_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pedidos');
    }
};
