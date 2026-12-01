<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('items_pedido', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pedido_id')->constrained('pedidos')->cascadeOnDelete();
            // Sin cascada: un plato con pedidos no se puede borrar de verdad (solo borrado lógico).
            $table->foreignId('plato_id')->constrained('platos');
            $table->unsignedSmallInteger('cantidad');
            // Precio del plato copiado al pedir: un cambio de precio no altera tickets viejos.
            $table->decimal('precio_unitario', 8, 2);
            $table->string('notas')->nullable();
            $table->timestamps();
        });

        DB::statement('ALTER TABLE items_pedido ADD CONSTRAINT items_pedido_cantidad_positiva CHECK (cantidad >= 1)');
        DB::statement('ALTER TABLE items_pedido ADD CONSTRAINT items_pedido_precio_no_negativo CHECK (precio_unitario >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('items_pedido');
    }
};
