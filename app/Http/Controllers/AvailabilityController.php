<?php

namespace App\Http\Controllers;

use App\Models\DiaAtencion;
use App\Models\Turno;
use App\Services\AvailabilityService;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AvailabilityController extends Controller
{
    /**
     * Estado de cada mesa para una fecha, un turno y un número de personas.
     * Lo consumen la lista de mesas y el mapa 3D.
     */
    public function __invoke(Request $request, AvailabilityService $disponibilidad): JsonResponse
    {
        $datos = $request->validate([
            // `bail` corta en el primer fallo: la regla de abajo solo se ejecuta con una fecha bien escrita.
            'fecha' => ['bail', 'required', 'date_format:Y-m-d', function (string $atributo, mixed $valor, Closure $fallar) {
                $dia = CarbonImmutable::createFromFormat('Y-m-d', $valor, config('app.timezone'));

                // Un día cerrado se rechaza aquí; si no, el mapa pintaría mesas libres y el error saldría recién al reservar.
                if (! DiaAtencion::estaAbierto($dia)) {
                    $fallar('El restaurante no atiende ese día.');
                }
            }],
            'turno_id' => ['required', 'integer', Rule::exists('turnos', 'id')->where('activo', true)],
            'personas' => ['required', 'integer', 'between:1,8'],
        ]);

        $fecha = CarbonImmutable::createFromFormat('Y-m-d', $datos['fecha'], config('app.timezone'))->startOfDay();

        return response()->json(
            $disponibilidad->forSlot($fecha, Turno::findOrFail($datos['turno_id']), (int) $datos['personas'])
        );
    }
}
