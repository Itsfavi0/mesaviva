<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Deja pasar solo a los usuarios cuyo rol esté en la lista de la ruta.
 * Uso: ->middleware('role:personal') o ->middleware('role:personal,administrador').
 * El administrador accede siempre.
 */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        // El administrador entra siempre; un usuario sin rol (o sin sesión) no entra a ninguna.
        if (! $request->user()?->tieneRol('administrador', ...$roles)) {
            abort(403);
        }

        return $next($request);
    }
}
