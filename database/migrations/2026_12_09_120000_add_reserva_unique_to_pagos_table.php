<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Una reserva se paga una sola vez (no hay división de la cuenta ni anulación). La aplicación ya lo
     * cuida; el índice único hace que la base de datos también lo exija, y así el reporte de ventas nunca
     * cuenta dos veces los platos de una cuenta.
     */
    public function up(): void
    {
        Schema::table('pagos', function (Blueprint $table) {
            $table->unique('reserva_id', 'pagos_una_por_reserva_unique');
        });
    }

    public function down(): void
    {
        Schema::table('pagos', function (Blueprint $table) {
            $table->dropUnique('pagos_una_por_reserva_unique');
        });
    }
};
