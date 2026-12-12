<?php

namespace App\Http\Controllers;

use App\Exceptions\Reservation\OutsideBookingWindow;
use App\Exceptions\Reservation\RestaurantClosed;
use App\Exceptions\Reservation\TooManyActiveReservations;
use App\Exceptions\Reservation\UserAlreadyBooked;
use App\Exceptions\Waitlist\AlreadyOnWaitlist;
use App\Exceptions\Waitlist\NoTableFits;
use App\Exceptions\Waitlist\TableStillAvailable;
use App\Http\Requests\StoreWaitlistRequest;
use App\Models\ListaEspera;
use App\Models\Turno;
use App\Services\WaitlistService;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Puerta de entrada HTTP de la lista de espera. Solo valida y traduce las respuestas: las reglas viven en WaitlistService.
 */
class WaitlistController extends Controller
{
    public function __construct(private WaitlistService $lista) {}

    /** Anotarse en la lista de espera de un turno lleno. */
    public function store(StoreWaitlistRequest $request): JsonResponse
    {
        $datos = $request->validated();

        try {
            $espera = $this->lista->join(
                $request->user(),
                Turno::findOrFail($datos['turno_id']),
                CarbonImmutable::createFromFormat('Y-m-d', $datos['fecha'], config('app.timezone'))->startOfDay(),
                (int) $datos['personas'],
            );
        } catch (AlreadyOnWaitlist|UserAlreadyBooked $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        } catch (TableStillAvailable|NoTableFits|RestaurantClosed|OutsideBookingWindow|TooManyActiveReservations $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'id' => $espera->id,
            'estado' => $espera->estado,
            'turno_id' => $espera->turno_id,
            'fecha' => $espera->fecha_reserva->toDateString(),
            'personas' => $espera->personas,
        ], 201);
    }

    /** Salir de la lista (o descartar un aviso). Desde la página responde JSON; desde un formulario vuelve al inicio. */
    public function destroy(Request $request, ListaEspera $espera): JsonResponse|RedirectResponse
    {
        Gate::authorize('leave', $espera);

        try {
            $espera = $this->lista->leave($espera, $request->user());
        } catch (DomainException $e) {
            return $request->expectsJson()
                ? response()->json(['message' => $e->getMessage()], 422)
                : redirect()->route('dashboard')->with('error', $e->getMessage());
        }

        return $request->expectsJson()
            ? response()->json(['id' => $espera->id, 'estado' => $espera->estado])
            : redirect()->route('dashboard')->with('status', 'Saliste de la lista de espera.');
    }
}
