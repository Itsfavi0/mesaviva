<?php

namespace App\Services;

use App\Models\EstadoReserva;
use App\Models\ItemPedido;
use App\Models\Mesa;
use App\Models\Pago;
use App\Models\Reserva;
use App\Models\Turno;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriodImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * El reporte de ventas del administrador: cuánto se cobró cada día, qué platos se venden más y qué
 * parte del local se llenó.
 *
 * No hay tablas de reportes: todo se calcula al pedirlo. Las ventas salen de `pagos` (lo que de verdad
 * se cobró en T19, con el monto congelado al pagar) y los platos de `items_pedido` de esas mismas cuentas
 * pagadas, así la gráfica de platos cuenta lo mismo que la de ventas.
 */
class SalesReport
{
    /**
     * Lo cobrado cada día entre `$from` y `$to` (ambos incluidos), según la fecha del pago.
     * Un día sin cobros sale con «0.00», para que la gráfica no se salte días.
     *
     * @return Collection<int, array{fecha: string, total: string}>
     */
    public function daily(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        // MySQL suma DECIMAL sin errores de coma flotante; se agrupa por el día del pago.
        $porDia = Pago::query()
            ->whereBetween('fecha_pago', [$from->startOfDay(), $to->endOfDay()])
            ->groupByRaw('DATE(fecha_pago)')
            ->selectRaw('DATE(fecha_pago) AS dia, SUM(monto) AS total')
            ->pluck('total', 'dia');

        return collect(CarbonPeriodImmutable::create($from->startOfDay(), '1 day', $to->startOfDay()))
            ->map(fn (CarbonImmutable $dia) => [
                'fecha' => $dia->toDateString(),
                'total' => number_format((float) ($porDia[$dia->toDateString()] ?? 0), 2, '.', ''),
            ])
            ->values();
    }

    /** Cuántas cuentas se cobraron entre `$from` y `$to` (incluidas las de S/ 0.00). */
    public function accounts(CarbonImmutable $from, CarbonImmutable $to): int
    {
        return Pago::whereBetween('fecha_pago', [$from->startOfDay(), $to->endOfDay()])->count();
    }

    /**
     * Los platos más vendidos por cantidad de unidades, de mayor a menor (con empate, por nombre).
     * Solo cuentan las cuentas pagadas; con fechas, las pagadas entre esos días. Un plato que salió del
     * menú (borrado suave) sigue apareciendo con su nombre.
     *
     * @return Collection<int, array{nombre: string, cantidad: int}>
     */
    public function topItems(int $limit, ?CarbonImmutable $from = null, ?CarbonImmutable $to = null): Collection
    {
        return ItemPedido::query()
            ->join('pedidos', 'pedidos.id', '=', 'items_pedido.pedido_id')
            ->join('pagos', 'pagos.reserva_id', '=', 'pedidos.reserva_id')
            ->join('platos', 'platos.id', '=', 'items_pedido.plato_id') // sin el filtro de borrados
            ->when($from, fn ($consulta) => $consulta->where('pagos.fecha_pago', '>=', $from->startOfDay()))
            ->when($to, fn ($consulta) => $consulta->where('pagos.fecha_pago', '<=', $to->endOfDay()))
            ->groupBy('platos.id', 'platos.nombre')
            ->select('platos.nombre', DB::raw('SUM(items_pedido.cantidad) AS cantidad'))
            ->orderByDesc('cantidad')
            ->orderBy('platos.nombre')
            ->limit($limit)
            ->toBase()
            ->get()
            ->map(fn ($fila) => ['nombre' => $fila->nombre, 'cantidad' => (int) $fila->cantidad]);
    }

    /**
     * La ocupación de un día, entre 0 y 1: reservas que llegaron (`sentada` o `completada`) dividido entre
     * los lugares que había (mesas activas × turnos activos). Un local sin mesas o sin turnos da 0.
     *
     * Usa las mesas y los turnos activos de hoy: si el administrador desactiva una mesa, la ocupación de
     * días pasados se recalcula con una mesa menos (no se guarda una foto del local de cada día).
     */
    public function occupancy(CarbonImmutable $date): float
    {
        $lugares = Mesa::where('activa', true)->count() * Turno::where('activo', true)->count();

        if ($lugares === 0) {
            return 0.0;
        }

        $llegaron = Reserva::query()
            ->whereDate('fecha_reserva', $date->toDateString())
            ->whereIn('estado_id', EstadoReserva::whereIn('codigo', ['sentada', 'completada'])->select('id'))
            ->count();

        return round(min(1, $llegaron / $lugares), 4);
    }
}
