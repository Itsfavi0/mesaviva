<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plato_alergeno', function (Blueprint $table) {
            $table->foreignId('plato_id')->constrained('platos')->cascadeOnDelete();
            $table->foreignId('alergeno_id')->constrained('alergenos')->cascadeOnDelete();
            $table->primary(['plato_id', 'alergeno_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plato_alergeno');
    }
};
