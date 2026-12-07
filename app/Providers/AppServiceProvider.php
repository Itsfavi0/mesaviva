<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Crear reservas: 10 intentos por minuto y por usuario (o por IP si no hay sesión).
        RateLimiter::for('reservas', fn (Request $request) => Limit::perMinute(10)
            ->by($request->user()?->id ?? $request->ip()));

        // Enviar rondas de pedido: 20 por minuto y por usuario (es mucho más de lo que pide una mesa; frena un error o un abuso).
        RateLimiter::for('pedidos', fn (Request $request) => Limit::perMinute(20)
            ->by($request->user()?->id ?? $request->ip()));
    }
}
