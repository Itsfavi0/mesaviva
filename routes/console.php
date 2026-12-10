<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Cada madrugada (hora de Lima), cierra las reservas de los días que ya pasaron y el personal dejó abiertas.
// Necesita el programador de Laravel: en la demostración, `php artisan schedule:work` en otra terminal, o correr
// el comando a mano.
Schedule::command('reservas:cerrar-dias-pasados')->dailyAt('04:00')->withoutOverlapping();
