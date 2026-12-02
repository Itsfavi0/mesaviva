<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Categoria;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Administración de las categorías del menú. Se ven en la misma pantalla que los platos
 * (PlatoController@index), por eso aquí no hay `index`, `create` ni `edit`.
 */
class CategoriaController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        Categoria::create($request->validate($this->reglas()));

        return redirect()->route('admin.menu.index')->with('status', 'Categoría creada.');
    }

    public function update(Request $request, Categoria $categoria): RedirectResponse
    {
        // Los errores van a una «bolsa» propia de esta categoría: si no, aparecerían en el formulario «Nueva categoría».
        $categoria->update($request->validateWithBag("categoria{$categoria->id}", $this->reglas($categoria)));

        return redirect()->route('admin.menu.index')->with('status', 'Categoría actualizada.');
    }

    /**
     * Una categoría con platos no se borra, ni siquiera si todos están «borrados»: esas filas siguen en
     * la tabla y la clave foránea la protege. Se avisa en vez de dejar que salga un error 500.
     */
    public function destroy(Categoria $categoria): RedirectResponse
    {
        if ($categoria->platos()->withTrashed()->exists()) {
            return redirect()->route('admin.menu.index')
                ->with('error', "La categoría «{$categoria->nombre}» tiene platos. Muévelos a otra categoría antes de borrarla.");
        }

        $categoria->delete();

        return redirect()->route('admin.menu.index')->with('status', 'Categoría eliminada.');
    }

    /** @return array<string, array<int, mixed>> */
    private function reglas(?Categoria $categoria = null): array
    {
        return [
            'nombre' => ['required', 'string', 'max:60', Rule::unique('categorias', 'nombre')->ignore($categoria)],
            'orden' => ['required', 'integer', 'min:0', 'max:65535'],
        ];
    }
}
