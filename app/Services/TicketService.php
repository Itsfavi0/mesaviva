<?php

namespace App\Services;

use App\Exceptions\Payment\OrdersStillPending;
use App\Exceptions\Payment\ReservationNotPayable;
use App\Models\EstadoReserva;
use App\Models\ItemPedido;
use App\Models\MetodoPago;
use App\Models\Pago;
use App\Models\Reserva;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * La cuenta de una reserva: el total y el pago simulado (no se guardan datos de tarjeta).
 *
 * No hay tabla de tickets: el ticket se calcula cada vez con las líneas de los pedidos, usando el precio
 * que se copió al pedir (`items_pedido.precio_unitario`). Por eso un plato que después subió de precio
 * o salió del menú se sigue cobrando como se pidió.
 */
class TicketService
{
    /** El total de todas las rondas, con dos decimales y punto («243.00»). */
    public function total(Reserva $reserva): string
    {
        // MySQL suma DECIMAL sin redondeos de coma flotante y devuelve el texto exacto.
        $suma = ItemPedido::query()
            ->join('pedidos', 'pedidos.id', '=', 'items_pedido.pedido_id')
            ->where('pedidos.reserva_id', $reserva->id)
            ->sum(DB::raw('items_pedido.cantidad * items_pedido.precio_unitario'));

        return number_format((float) $suma, 2, '.', '');
    }

    /**
     * Cobra la cuenta: registra el pago por el total y pasa la reserva a `completada`.
     *
     * Todo va en una transacción que bloquea la fila de la reserva (`lockForUpdate`). `OrderService::place`
     * bloquea la misma fila, así que una ronda que llega mientras se cobra espera y después ve la reserva
     * completada (no se cuela un plato sin pagar). El cambio de estado es además un UPDATE condicionado
     * (`WHERE estado = sentada`), como en ReservationService: una copia vieja no cobra dos veces.
     *
     * La reserva sigue con `activa = 1`: la mesa queda ocupada hasta que termine el turno, como antes de pagar.
     *
     * @throws ReservationNotPayable si la reserva no está sentada (incluye «ya pagada»)
     * @throws OrdersStillPending si alguna ronda no se entregó
     */
    public function pay(Reserva $reserva, MetodoPago $metodo): Pago
    {
        return DB::transaction(function () use ($reserva, $metodo) {
            $reserva = Reserva::with('estado')->lockForUpdate()->findOrFail($reserva->id);

            if ($reserva->estado->codigo !== 'sentada') {
                throw new ReservationNotPayable;
            }

            $sinEntregar = $reserva->pedidos()
                ->whereHas('estado', fn ($estado) => $estado->where('codigo', '!=', 'entregado'))
                ->exists();

            if ($sinEntregar) {
                throw new OrdersStillPending;
            }

            $filas = Reserva::whereKey($reserva->id)
                ->where('estado_id', $this->estadoId('sentada'))
                ->update(['estado_id' => $this->estadoId('completada')]);

            if ($filas !== 1) {
                throw new ReservationNotPayable;
            }

            return Pago::create([
                'reserva_id' => $reserva->id,
                'metodo_pago_id' => $metodo->id,
                'monto' => $this->total($reserva),
                'fecha_pago' => CarbonImmutable::now(),
            ])->load('metodoPago');
        });
    }

    private function estadoId(string $codigo): int
    {
        return EstadoReserva::where('codigo', $codigo)->firstOrFail()->id;
    }
}
