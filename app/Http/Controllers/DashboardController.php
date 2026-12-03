<?php

namespace App\Http\Controllers;

use App\Models\Reserva;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * La página de inicio de quien ya inició sesión. Cada rol ve lo suyo:
 * el cliente, su próxima reserva; el personal y el administrador, sus accesos de trabajo.
 * No tiene reglas de negocio: solo busca la reserva y deja que la vista elija qué mostrar.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $usuario = $request->user();

        return view('dashboard', [
            'primerNombre' => strtok(trim($usuario->name), ' ') ?: $usuario->name,
            'proxima' => $this->proximaReserva($usuario),
        ]);
    }

    /** La reserva viva (confirmada o sentada) más cercana, de hoy en adelante; `null` si no hay. */
    private function proximaReserva($usuario): ?Reserva
    {
        return $usuario->reservas()
            ->pendientes()
            ->with(['mesa.zona', 'turno', 'estado'])
            ->get()
            ->sortBy(fn (Reserva $reserva) => $reserva->fecha_reserva->toDateString().' '.$reserva->turno->hora_inicio)
            ->first();
    }
}
