<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Pago simulado: no se guardan datos de tarjeta.
        Schema::create('pagos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reserva_id')->constrained('reservas');
            $table->foreignId('metodo_pago_id')->constrained('metodos_pago');
            $table->decimal('monto', 10, 2);
            $table->dateTime('fecha_pago');
            $table->timestamps();

            $table->index('fecha_pago');
        });

        DB::statement('ALTER TABLE pagos ADD CONSTRAINT pagos_monto_no_negativo CHECK (monto >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('pagos');
    }
};
