<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\Local\LocalChangeBlocked;
use App\Http\Controllers\Controller;
use App\Http\Requests\TurnoRequest;
use App\Models\Turno;
use App\Services\LocalService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Administración de los turnos de reserva. Las reglas de cambio (reservas pendientes) viven en LocalService.
 */
class TurnoController extends Controller
{
    public function __construct(private LocalService $local) {}

    public function index(): View
    {
        return view('admin.local.turnos.index', [
            'turnos' => Turno::withCount(['reservas as pendientes' => fn ($consulta) => $consulta->pendientes()])
                ->orderBy('hora_inicio')
                ->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.local.turnos.form', ['turno' => new Turno(['activo' => true])]);
    }

    public function store(TurnoRequest $request): RedirectResponse
    {
        Turno::create($request->validated());

        return redirect()->route('admin.local.turnos.index')->with('status', 'Turno creado.');
    }

    public function edit(Turno $turno): View
    {
        return view('admin.local.turnos.form', ['turno' => $turno]);
    }

    public function update(TurnoRequest $request, Turno $turno): RedirectResponse
    {
        try {
            $this->local->actualizarTurno($turno, $request->validated());
        } catch (LocalChangeBlocked $e) {
            return back()->withInput()->withErrors([$e->campo => $e->getMessage()]);
        }

        return redirect()->route('admin.local.turnos.index')->with('status', 'Turno actualizado.');
    }

    public function destroy(Turno $turno): RedirectResponse
    {
        try {
            $this->local->eliminarTurno($turno);
        } catch (LocalChangeBlocked $e) {
            return redirect()->route('admin.local.turnos.index')->with('error', $e->getMessage());
        }

        return redirect()->route('admin.local.turnos.index')->with('status', 'Turno eliminado.');
    }
}
