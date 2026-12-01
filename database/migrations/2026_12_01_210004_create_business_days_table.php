<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // weekday: 0 = domingo ... 6 = sábado (igual que Carbon::dayOfWeek).
        Schema::create('business_days', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('weekday')->unique();
            $table->boolean('is_open')->default(true);
        });

        DB::statement('ALTER TABLE business_days ADD CONSTRAINT business_days_weekday_range CHECK (weekday BETWEEN 0 AND 6)');
    }

    public function down(): void
    {
        Schema::dropIfExists('business_days');
    }
};
