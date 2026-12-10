<?php

namespace App\Services;

use App\Models\DiaAtencion;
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
     * La asistencia entre `$from` y `$to` (por fecha de la reserva): cuántas reservas hubo y cómo terminaron.
     * No necesita pedidos ni pagos: es lo que usa el reporte cuando el sistema es solo de reservas.
     *
     *  - `llegaron`: sentadas o completadas;
     *  - `no_presentado`, `canceladas`, `por_llegar` (confirmadas que todavía no llegan);
     *  - `asistencia`: llegaron ÷ (llegaron + no se presentaron), entre 0 y 1, o `null` si nadie tenía que llegar
     *    (las canceladas no cuentan: el cliente avisó y la mesa se liberó).
     *
     * @return array{reservas: int, llegaron: int, no_presentado: int, canceladas: int, por_llegar: int, asistencia: ?float}
     */
    public function attendance(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $porEstado = Reserva::query()
            ->join('estados_reserva', 'estados_reserva.id', '=', 'reservas.estado_id')
            ->whereBetween('reservas.fecha_reserva', [$from->toDateString(), $to->toDateString()])
            ->groupBy('estados_reserva.codigo')
            ->selectRaw('estados_reserva.codigo AS codigo, COUNT(*) AS total')
            ->toBase()
            ->pluck('total', 'codigo');

        $cuenta = fn (string ...$codigos) => (int) collect($codigos)->sum(fn (string $codigo) => (int) ($porEstado[$codigo] ?? 0));
        $llegaron = $cuenta('sentada', 'completada');
        $noPresentado = $cuenta('no_presentado');

        return [
            'reservas' => (int) $porEstado->sum(),
            'llegaron' => $llegaron,
            'no_presentado' => $noPresentado,
            'canceladas' => $cuenta('cancelada'),
            'por_llegar' => $cuenta('confirmada'),
            'asistencia' => $llegaron + $noPresentado === 0 ? null : round($llegaron / ($llegaron + $noPresentado), 4),
        ];
    }

    /**
     * La ocupación de un día, entre 0 y 1: reservas que llegaron (`sentada` o `completada`) dividido entre
     * los lugares que había (mesas activas × turnos activos). Un local sin mesas o sin turnos da 0.
     *
     * Usa las mesas y los turnos activos de hoy, tanto para contar los lugares como las llegadas: si el
     * administrador desactiva una mesa, esa mesa sale de las dos cuentas (no se guarda una foto del local
     * de cada día). Es el día completo; para el reporte por días (con hoy a medias y días cerrados) se usa
     * `occupancyByDay`.
     */
    public function occupancy(CarbonImmutable $date): float
    {
        $lugares = Mesa::where('activa', true)->count() * Turno::where('activo', true)->count();

        if ($lugares === 0) {
            return 0.0;
        }

        $llegaron = $this->llegadasPorDia($date, $date)[$date->toDateString()] ?? 0;

        return round(min(1, $llegaron / $lugares), 4);
    }

    /**
     * La ocupación de cada día entre `$from` y `$to`, con pocas consultas (una para las mesas, una para los
     * turnos, una para los días de atención y una para las llegadas de todo el rango).
     *
     * Cada día trae `ocupacion` (0 a 1, o `null`) y `motivo` (por qué es `null`):
     *  - `futuro`: el día todavía no llega;
     *  - `por_empezar`: es hoy y todavía no empezó ningún turno (si no, saldría 0 % hasta la primera hora);
     *  - `cerrado`: el local no abre ese día de la semana y ese día no hubo llegadas.
     *
     * Hoy se cuenta solo contra los turnos que ya empezaron. Un día pasado con llegadas cuenta como abierto
     * aunque hoy el local ya no abra ese día de la semana (cerrar los lunes no debe borrar los lunes con ventas).
     *
     * @return Collection<int, array{fecha: string, ocupacion: ?float, motivo: ?string}>
     */
    public function occupancyByDay(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        $ahora = CarbonImmutable::now();
        $hoy = $ahora->startOfDay();

        $mesas = Mesa::where('activa', true)->count();
        $inicios = Turno::where('activo', true)->pluck('hora_inicio')->map(fn ($hora) => (string) $hora);
        $diasAbiertos = DiaAtencion::where('abierto', true)->pluck('dia_semana')->all();
        $llegadas = $this->llegadasPorDia($from, $to);

        return collect(CarbonPeriodImmutable::create($from->startOfDay(), '1 day', $to->startOfDay()))
            ->map(function (CarbonImmutable $dia) use ($ahora, $hoy, $mesas, $inicios, $diasAbiertos, $llegadas) {
                $fecha = $dia->toDateString();
                $llegaron = $llegadas[$fecha] ?? 0;
                $sinDato = fn (string $motivo) => ['fecha' => $fecha, 'ocupacion' => null, 'motivo' => $motivo];

                if ($dia->gt($hoy)) {
                    return $sinDato('futuro');
                }

                if (! in_array($dia->dayOfWeek, $diasAbiertos, true) && $llegaron === 0) {
                    return $sinDato('cerrado');
                }

                $turnos = $dia->isSameDay($hoy)
                    ? $inicios->filter(fn (string $inicio) => $inicio <= $ahora->format('H:i:s'))
                    : $inicios;

                if ($dia->isSameDay($hoy) && $turnos->isEmpty() && $llegaron === 0) {
                    return $sinDato('por_empezar');
                }

                $lugares = $mesas * $turnos->count();

                return [
                    'fecha' => $fecha,
                    'ocupacion' => $lugares === 0 ? 0.0 : round(min(1, $llegaron / $lugares), 4),
                    'motivo' => null,
                ];
            })
            ->values();
    }

    /**
     * Cuántas reservas llegaron (`sentada` o `completada`) cada día del rango, solo en mesas y turnos
     * activos (los mismos que cuentan para los lugares). Una sola consulta con `BETWEEN`, que usa el
     * índice de `fecha_reserva`.
     *
     * @return array<string, int> fecha («2026-12-05») => llegadas
     */
    private function llegadasPorDia(CarbonImmutable $from, CarbonImmutable $to): array
    {
        return Reserva::query()
            ->join('mesas', 'mesas.id', '=', 'reservas.mesa_id')
            ->join('turnos', 'turnos.id', '=', 'reservas.turno_id')
            ->where('mesas.activa', true)
            ->where('turnos.activo', true)
            ->whereBetween('reservas.fecha_reserva', [$from->toDateString(), $to->toDateString()])
            ->whereIn('reservas.estado_id', EstadoReserva::whereIn('codigo', ['sentada', 'completada'])->select('id'))
            ->groupBy('reservas.fecha_reserva')
            ->selectRaw('reservas.fecha_reserva AS dia, COUNT(*) AS llegaron')
            ->toBase()
            ->get()
            ->mapWithKeys(fn ($fila) => [substr((string) $fila->dia, 0, 10) => (int) $fila->llegaron])
            ->all();
    }
}
