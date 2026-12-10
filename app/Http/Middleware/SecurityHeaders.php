<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cabeceras de seguridad básicas en cada respuesta: que otro sitio no pueda meter las páginas en un marco
 * (`X-Frame-Options`), que el navegador no adivine el tipo de un archivo (`nosniff`) y que no mande la dirección
 * completa a otros sitios (`Referrer-Policy`). En producción Nginx pone las mismas; así también valen con
 * `php artisan serve`. No hay `Content-Security-Policy`: Alpine necesita `unsafe-eval` y no aportaría mucho.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $respuesta = $next($request);

        foreach ([
            'X-Frame-Options' => 'SAMEORIGIN',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
        ] as $cabecera => $valor) {
            if (! $respuesta->headers->has($cabecera)) {
                $respuesta->headers->set($cabecera, $valor);
            }
        }

        return $respuesta;
    }
}
