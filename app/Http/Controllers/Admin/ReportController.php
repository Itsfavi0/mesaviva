<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\SalesReport;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

/**
 * El reporte (T20): ventas por día, platos más vendidos y ocupación, entre dos fechas. Sin pedidos, en vez de
 * ventas y platos muestra la asistencia (cuántos llegaron y cuántos no).
 * Solo el administrador (lo exige la ruta). Los cálculos viven en SalesReport.
 */
class ReportController extends Controller
{
    /** Días que se muestran si no se eligen fechas: los últimos 14, hoy incluido. */
    private const DIAS_POR_DEFECTO = 14;

    /** El rango más largo que se acepta (la ocupación se calcula día por día). */
    private const DIAS_MAXIMOS = 92;

    /** Cuántos platos entran en el ranking. */
    private const PLATOS_EN_RANKING = 8;

    public function index(Request $request, SalesReport $reporte): View
    {
        // Se valida a mano (y no con `$request->validate`) para no redirigir: esta página se lee con GET, y
        // una redirección a «la página anterior» podía llevar a otro lado sin mostrar el aviso. Si algo
        // falla, se muestran los últimos 14 días y el motivo, y los campos conservan lo que se escribió.
        $validador = Validator::make($request->query(), [
            'desde' => ['nullable', 'string', 'date_format:Y-m-d', 'required_with:hasta'],
            'hasta' => ['bail', 'nullable', 'string', 'date_format:Y-m-d', 'required_with:desde', 'after_or_equal:desde', $this->rangoMaximo($request)],
        ], [], ['desde' => 'desde', 'hasta' => 'hasta']);

        $valido = ! $validador->fails();
        $datos = $valido ? $validador->validated() : [];

        $hasta = isset($datos['hasta']) ? CarbonImmutable::parse($datos['hasta']) : CarbonImmutable::today();
        $desde = isset($datos['desde']) ? CarbonImmutable::parse($datos['desde']) : $hasta->subDays(self::DIAS_POR_DEFECTO - 1);

        $ventas = $reporte->daily($desde, $hasta);
        $platos = $reporte->topItems(self::PLATOS_EN_RANKING, $desde, $hasta);

        // La ocupación solo se calcula los días que el local abre y que ya llegaron (hoy, contra los turnos que
        // ya empezaron): un día cerrado o futuro no es un día vacío (saldría 0 % y bajaría el promedio).
        $ocupacion = $reporte->occupancyByDay($desde, $hasta);
        $diasAbiertos = $ocupacion->whereNotNull('ocupacion');

        $total = $ventas->sum(fn ($dia) => (float) $dia['total']);
        $cuentas = $reporte->accounts($desde, $hasta);

        return view('admin.reportes.index', [
            'desde' => $desde,
            'hasta' => $hasta,
            // Lo que se muestra en los campos: lo escrito si hubo error (para corregirlo), si no, el rango real.
            'valorDesde' => $valido ? $desde->toDateString() : $this->texto($request->query('desde'), $desde),
            'valorHasta' => $valido ? $hasta->toDateString() : $this->texto($request->query('hasta'), $hasta),
            'errores' => $validador->errors(),
            // Con los pedidos apagados (config/mesaviva.php) no hay ventas que reportar: se reporta la asistencia.
            'conPedidos' => (bool) config('mesaviva.pedidos'),
            'asistencia' => $reporte->attendance($desde, $hasta),
            'ventas' => $ventas,
            'platos' => $platos,
            'ocupacion' => $ocupacion,
            'total' => $total,
            'cuentas' => $cuentas,
            'promedio' => $cuentas > 0 ? $total / $cuentas : null,
            'ocupacionMedia' => $diasAbiertos->isEmpty() ? null : $diasAbiertos->avg('ocupacion'),
            'mejorDia' => $total > 0 ? $ventas->sortByDesc(fn ($dia) => (float) $dia['total'])->first() : null,
        ]);
    }

    /** Lo que se escribió en un campo, si es texto; si vino otra cosa (un arreglo), la fecha por defecto. */
    private function texto(mixed $valor, CarbonImmutable $defecto): string
    {
        return is_string($valor) ? $valor : $defecto->toDateString();
    }

    /** Regla: entre «desde» y «hasta» no puede haber más de DIAS_MAXIMOS días. */
    private function rangoMaximo(Request $request): Closure
    {
        return function (string $atributo, mixed $valor, Closure $fallar) use ($request) {
            $desde = (string) $request->input('desde');
            $esFecha = fn (string $texto) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $texto) === 1 && strtotime($texto) !== false;

            if (! $esFecha($desde) || ! $esFecha((string) $valor)) {
                return; // date_format ya avisa
            }

            if (CarbonImmutable::parse($desde)->diffInDays(CarbonImmutable::parse($valor)) + 1 > self::DIAS_MAXIMOS) {
                $fallar('El rango puede tener como máximo '.self::DIAS_MAXIMOS.' días.');
            }
        };
    }
}
