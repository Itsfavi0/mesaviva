<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Deja pasar solo si los pedidos están prendidos (`config('mesaviva.pedidos')`). Con ellos apagados, las rutas de
 * pedidos, cocina, ticket y pago responden 404: para quien las pida, es como si no existieran.
 */
class EnsureOrdersEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(config('mesaviva.pedidos'), 404);

        return $next($request);
    }
}
