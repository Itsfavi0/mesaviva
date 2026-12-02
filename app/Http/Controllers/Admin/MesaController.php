<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\Local\LocalChangeBlocked;
use App\Http\Controllers\Controller;
use App\Http\Requests\MesaRequest;
use App\Models\Mesa;
use App\Models\Zona;
use App\Services\LocalService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Administración de las mesas del local. Las reglas de cambio (reservas pendientes) viven en LocalService.
 */
class MesaController extends Controller
{
    public function __construct(private LocalService $local) {}

    /** Todas las mesas (también las desactivadas), agrupadas por piso. */
    public function index(): View
    {
        return view('admin.local.mesas.index', [
            'pisos' => Mesa::with('zona')->orderBy('piso')->orderBy('numero')->get()->groupBy('piso'),
        ]);
    }

    public function create(): View
    {
        return view('admin.local.mesas.form', $this->datosDelFormulario(new Mesa(['piso' => 1, 'capacidad' => 4, 'forma' => 'redonda', 'activa' => true])));
    }

    public function store(MesaRequest $request): RedirectResponse
    {
        Mesa::create($request->validated());

        return redirect()->route('admin.local.mesas.index')->with('status', 'Mesa creada.');
    }

    public function edit(Mesa $mesa): View
    {
        return view('admin.local.mesas.form', $this->datosDelFormulario($mesa));
    }

    public function update(MesaRequest $request, Mesa $mesa): RedirectResponse
    {
        try {
            $this->local->actualizarMesa($mesa, $request->validated());
        } catch (LocalChangeBlocked $e) {
            // El aviso aparece junto al campo que lo causó, y el formulario conserva lo escrito.
            return back()->withInput()->withErrors([$e->campo => $e->getMessage()]);
        }

        return redirect()->route('admin.local.mesas.index')->with('status', 'Mesa actualizada.');
    }

    public function destroy(Mesa $mesa): RedirectResponse
    {
        try {
            $this->local->eliminarMesa($mesa);
        } catch (LocalChangeBlocked $e) {
            return redirect()->route('admin.local.mesas.index')->with('error', $e->getMessage());
        }

        return redirect()->route('admin.local.mesas.index')->with('status', 'Mesa eliminada.');
    }

    /** @return array{mesa: Mesa, zonas: \Illuminate\Support\Collection} */
    private function datosDelFormulario(Mesa $mesa): array
    {
        return ['mesa' => $mesa, 'zonas' => Zona::orderBy('nombre')->get()];
    }
}
