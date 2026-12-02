<?php

namespace App\Http\Controllers;

use App\Models\Turno;
use App\Services\AvailabilityService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AvailabilityController extends Controller
{
    /**
     * Estado de cada mesa para una fecha, un turno y un número de personas.
     * Lo consumen el plano 2D y el mapa 3D.
     */
    public function __invoke(Request $request, AvailabilityService $disponibilidad): JsonResponse
    {
        $datos = $request->validate([
            'fecha' => ['required', 'date_format:Y-m-d'],
            'turno_id' => ['required', 'integer', Rule::exists('turnos', 'id')->where('activo', true)],
            'personas' => ['required', 'integer', 'between:1,8'],
        ]);

        $fecha = CarbonImmutable::createFromFormat('Y-m-d', $datos['fecha'], config('app.timezone'))->startOfDay();

        return response()->json(
            $disponibilidad->forSlot($fecha, Turno::findOrFail($datos['turno_id']), (int) $datos['personas'])
        );
    }
}
