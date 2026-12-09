<?php

namespace App\Http\Controllers;

use App\Exceptions\Payment\OrdersStillPending;
use App\Exceptions\Payment\ReservationNotPayable;
use App\Exceptions\Payment\TicketChanged;
use App\Http\Requests\PayTicketRequest;
use App\Models\MetodoPago;
use App\Models\Reserva;
use App\Services\TicketService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * El ticket de una reserva (vista imprimible) y el cobro simulado. Solo el administrador (lo exige la ruta).
 * Las reglas (qué se puede cobrar y cuánto) viven en TicketService.
 */
class TicketController extends Controller
{
    public function __construct(private TicketService $tickets) {}

    public function show(Reserva $reserva): View
    {
        $reserva->load([
            'user', 'mesa.zona', 'turno', 'estado',
            // `items.plato` ya trae los platos borrados (withTrashed en ItemPedido::plato).
            'pedidos' => fn ($pedidos) => $pedidos->orderBy('id')->with(['estado', 'items.plato']),
            'pagos.metodoPago',
        ]);

        return view('tickets.show', [
            'reserva' => $reserva,
            'total' => $this->tickets->total($reserva),
            'pago' => $reserva->pagos->sortByDesc('id')->first(),
            'sinEntregar' => $reserva->pedidos->contains(fn ($pedido) => $pedido->estado->codigo !== 'entregado'),
            'metodos' => MetodoPago::orderBy('id')->get(),
        ]);
    }

    public function pay(PayTicketRequest $request, Reserva $reserva): RedirectResponse
    {
        $metodo = MetodoPago::findOrFail($request->validated('metodo_pago_id'));

        try {
            $pago = $this->tickets->pay($reserva, $metodo, $request->validated('total_visto'));
        } catch (ReservationNotPayable|OrdersStillPending|TicketChanged $e) {
            return redirect()->route('tickets.show', $reserva)->with('error', $e->getMessage());
        }

        return redirect()->route('tickets.show', $reserva)
            ->with('status', 'Cuenta cobrada: S/ '.number_format((float) $pago->monto, 2).' con '.mb_strtolower($metodo->etiqueta).'.');
    }
}
