<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\Local\LocalChangeBlocked;
use App\Http\Controllers\Controller;
use App\Models\DiaAtencion;
use App\Services\LocalService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Los días de la semana en que el local abre. Los siete se editan juntos, en un solo formulario.
 */
class DiaAtencionController extends Controller
{
    public function __construct(private LocalService $local) {}

    public function edit(): View
    {
        // De lunes a domingo (en la base el domingo es el 0).
        $dias = DiaAtencion::all()->sortBy(fn (DiaAtencion $dia) => ($dia->dia_semana + 6) % 7)->values();

        return view('admin.local.dias', ['dias' => $dias]);
    }

    public function update(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'abierto' => ['nullable', 'array'],
            'abierto.*' => ['boolean'],
        ]);

        // Una casilla sin marcar no se envía: el día que no aparece en `abierto` queda cerrado.
        $abiertos = collect(range(0, 6))
            ->mapWithKeys(fn (int $dia) => [$dia => (bool) ($datos['abierto'][$dia] ?? false)])
            ->all();

        try {
            $this->local->guardarDias($abiertos);
        } catch (LocalChangeBlocked $e) {
            return back()->withInput()->withErrors([$e->campo => $e->getMessage()]);
        }

        return redirect()->route('admin.local.dias.edit')->with('status', 'Días de atención guardados.');
    }
}
