<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\PlatoRequest;
use App\Models\Alergeno;
use App\Models\Categoria;
use App\Models\Plato;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Administración del menú: lista y CRUD de platos. Los platos usan borrado lógico.
 */
class PlatoController extends Controller
{
    /** El menú completo: cada categoría con sus platos (los borrados no salen). */
    public function index(): View
    {
        $categorias = Categoria::query()
            ->orderBy('orden')
            ->orderBy('nombre')
            ->with(['platos' => fn ($consulta) => $consulta->with('alergenos')->orderBy('nombre')])
            ->get();

        return view('admin.menu.index', ['categorias' => $categorias]);
    }

    public function create(): View
    {
        return view('admin.menu.plato-form', $this->datosDelFormulario(new Plato(['disponible' => true])));
    }

    public function store(PlatoRequest $request): RedirectResponse
    {
        $plato = new Plato($request->safe()->except(['imagen', 'alergenos']));

        if ($request->hasFile('imagen')) {
            $plato->ruta_imagen = $this->guardarFoto($request->file('imagen'), $plato->nombre);
        }

        $plato->save();
        $plato->alergenos()->sync($request->validated('alergenos', []));

        return redirect()->route('admin.menu.index')->with('status', 'Plato creado.');
    }

    public function edit(Plato $plato): View
    {
        return view('admin.menu.plato-form', $this->datosDelFormulario($plato->load('alergenos')));
    }

    public function update(PlatoRequest $request, Plato $plato): RedirectResponse
    {
        $plato->fill($request->safe()->except(['imagen', 'alergenos']));

        // Sin foto nueva, se conserva la actual. La foto anterior no se borra del disco: puede ser
        // una del repositorio (las del menú de demostración) y borrarla dejaría un cambio sin commit.
        if ($request->hasFile('imagen')) {
            $plato->ruta_imagen = $this->guardarFoto($request->file('imagen'), $plato->nombre);
        }

        $plato->save();
        $plato->alergenos()->sync($request->validated('alergenos', []));

        return redirect()->route('admin.menu.index')->with('status', 'Plato actualizado.');
    }

    /** Borrado lógico: el plato deja de salir en el menú, pero los pedidos y tickets antiguos lo siguen mostrando. */
    public function destroy(Plato $plato): RedirectResponse
    {
        $plato->delete();

        return redirect()->route('admin.menu.index')->with('status', 'Plato eliminado del menú.');
    }

    /** Guarda la foto en public/images/menu (disco `menu`) y devuelve su ruta relativa a `public/`. */
    private function guardarFoto(UploadedFile $archivo, string $nombreDelPlato): string
    {
        $nombreDeArchivo = Str::slug($nombreDelPlato).'-'.Str::lower(Str::random(6)).'.'.$archivo->extension();

        Storage::disk('menu')->putFileAs('', $archivo, $nombreDeArchivo);

        return 'images/menu/'.$nombreDeArchivo;
    }

    /** @return array{plato: Plato, categorias: \Illuminate\Support\Collection, alergenos: \Illuminate\Support\Collection} */
    private function datosDelFormulario(Plato $plato): array
    {
        return [
            'plato' => $plato,
            'categorias' => Categoria::orderBy('orden')->orderBy('nombre')->get(),
            'alergenos' => Alergeno::orderBy('nombre')->get(),
        ];
    }
}
