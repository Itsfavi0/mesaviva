<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Los usuarios que aún no tengan rol pasan a «cliente» antes de exigir el rol.
        DB::table('roles')->insertOrIgnore(['codigo' => 'cliente', 'etiqueta' => 'Cliente']);
        $clienteId = DB::table('roles')->where('codigo', 'cliente')->value('id');
        DB::table('users')->whereNull('rol_id')->update(['rol_id' => $clienteId]);

        Schema::table('users', function (Blueprint $table) {
            $table->unsignedBigInteger('rol_id')->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedBigInteger('rol_id')->nullable()->change();
        });
    }
};
