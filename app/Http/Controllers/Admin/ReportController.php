<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DiaAtencion;
use App\Services\SalesReport;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriodImmutable;
use Closure;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * El reporte de ventas (T20): ventas por día, platos más vendidos y ocupación, entre dos fechas.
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
        $datos = $request->validate([
            'desde' => ['nullable', 'date_format:Y-m-d', 'required_with:hasta'],
            'hasta' => ['bail', 'nullable', 'date_format:Y-m-d', 'required_with:desde', 'after_or_equal:desde', $this->rangoMaximo($request)],
        ], [], ['desde' => 'desde', 'hasta' => 'hasta']);

        $hasta = isset($datos['hasta']) ? CarbonImmutable::parse($datos['hasta']) : CarbonImmutable::today();
        $desde = isset($datos['desde']) ? CarbonImmutable::parse($datos['desde']) : $hasta->subDays(self::DIAS_POR_DEFECTO - 1);

        $ventas = $reporte->daily($desde, $hasta);
        $platos = $reporte->topItems(self::PLATOS_EN_RANKING, $desde, $hasta);

        // La ocupación solo se calcula los días que el local abre y que ya llegaron: un día cerrado o futuro
        // no es un día vacío (saldría 0 % y bajaría el promedio).
        $hoy = CarbonImmutable::today();
        $ocupacion = collect(CarbonPeriodImmutable::create($desde, '1 day', $hasta))
            ->map(fn (CarbonImmutable $dia) => [
                'fecha' => $dia->toDateString(),
                'ocupacion' => $dia->lte($hoy) && DiaAtencion::estaAbierto($dia) ? $reporte->occupancy($dia) : null,
            ])
            ->values();
        $diasAbiertos = $ocupacion->whereNotNull('ocupacion');

        $total = $ventas->sum(fn ($dia) => (float) $dia['total']);
        $cuentas = $reporte->accounts($desde, $hasta);

        return view('admin.reportes.index', [
            'desde' => $desde,
            'hasta' => $hasta,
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
