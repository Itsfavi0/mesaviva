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
        $codigo = $request->user()?->rol?->codigo;

        if ($codigo === null) {
            abort(403);
        }

        if ($codigo !== 'administrador' && ! in_array($codigo, $roles, true)) {
            abort(403);
        }

        return $next($request);
    }
}
