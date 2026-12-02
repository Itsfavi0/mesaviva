<?php

namespace App\Http\Controllers;

use App\Models\Alergeno;
use App\Models\Categoria;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * La carta pública: platos disponibles por categoría, con un filtro que oculta los platos
 * que contienen ciertos alérgenos. No pide iniciar sesión.
 */
class MenuController extends Controller
{
    public function index(Request $request): View
    {
        $alergenos = Alergeno::orderBy('nombre')->get();

        // `?sin[]=3&sin[]=5`: ids de alérgenos a evitar. Cualquiera puede escribir lo que quiera en la dirección,
        // así que solo se aceptan cadenas con dígitos (un arreglo dentro del arreglo daría error 500) y, de esas,
        // solo los ids que existen (así nadie manda miles de valores a la consulta).
        $sin = collect($request->array('sin'))
            ->filter(fn ($id) => is_string($id) && ctype_digit($id))
            ->map(fn ($id) => (int) $id)
            ->intersect($alergenos->pluck('id'))
            ->unique()
            ->values();

        $categorias = Categoria::query()
            ->orderBy('orden')
            ->orderBy('nombre')
            ->with(['platos' => fn ($consulta) => $consulta
                ->where('disponible', true)
                // Sin ningún alérgeno de la lista: whereDoesntHave deja fuera al plato que tenga alguno.
                ->when($sin->isNotEmpty(), fn ($q) => $q->whereDoesntHave(
                    'alergenos',
                    fn ($alergeno) => $alergeno->whereIn('alergenos.id', $sin),
                ))
                ->with('alergenos')
                ->orderBy('id')])
            ->get()
            // Una categoría sin platos que ofrecer (agotados, o todos con el alérgeno) no se muestra.
            ->filter(fn (Categoria $categoria) => $categoria->platos->isNotEmpty())
            ->values();

        return view('menu', [
            'categorias' => $categorias,
            'alergenos' => $alergenos,
            'seleccionados' => $alergenos->whereIn('id', $sin->all())->values(),
            'hayFiltro' => $sin->isNotEmpty(),
        ]);
    }
}
