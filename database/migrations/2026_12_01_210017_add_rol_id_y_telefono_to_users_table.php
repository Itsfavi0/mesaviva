<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Nullable por ahora: el registro de Breeze todavía no asigna rol.
            // La tarea T6 hace que el registro asigne el rol «cliente».
            $table->foreignId('rol_id')->nullable()->after('password')->constrained('roles');
            $table->string('telefono', 20)->nullable()->after('email');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('rol_id');
            $table->dropColumn('telefono');
        });
    }
};
