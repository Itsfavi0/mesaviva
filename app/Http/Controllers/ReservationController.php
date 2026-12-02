<?php

namespace App\Http\Controllers;

use App\Exceptions\Reservation\CancellationTooLate;
use App\Exceptions\Reservation\InvalidPartySize;
use App\Exceptions\Reservation\OutsideBookingWindow;
use App\Exceptions\Reservation\RestaurantClosed;
use App\Exceptions\Reservation\TableAlreadyBooked;
use App\Exceptions\Reservation\UserAlreadyBooked;
use App\Http\Requests\StoreReservationRequest;
use App\Models\Mesa;
use App\Models\Reserva;
use App\Models\Turno;
use App\Services\ReservationService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Puerta de entrada HTTP de las reservas del cliente. Solo valida y traduce las respuestas:
 * las reglas viven en ReservationService.
 */
class ReservationController extends Controller
{
    public function __construct(private ReservationService $reservas) {}

    /** Las reservas de quien tiene la sesión, la más reciente primero. */
    public function index(Request $request): View
    {
        $reservas = $request->user()->reservas()
            ->with(['mesa.zona', 'turno', 'estado'])
            ->orderByDesc('fecha_reserva')
            ->orderByDesc('id')
            ->get();

        return view('reservas.index', ['reservas' => $reservas]);
    }

    public function store(StoreReservationRequest $request): JsonResponse
    {
        $datos = $request->validated();

        try {
            $reserva = $this->reservas->book(
                $request->user(),
                Mesa::findOrFail($datos['mesa_id']),
                Turno::findOrFail($datos['turno_id']),
                CarbonImmutable::createFromFormat('Y-m-d', $datos['fecha'], config('app.timezone'))->startOfDay(),
                (int) $datos['personas'],
            );
        } catch (TableAlreadyBooked|UserAlreadyBooked $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        } catch (InvalidPartySize|RestaurantClosed|OutsideBookingWindow $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json($this->resumen($reserva), 201);
    }

    public function destroy(Request $request, Reserva $reserva): JsonResponse|RedirectResponse
    {
        Gate::authorize('cancel', $reserva);

        try {
            $reserva = $this->reservas->cancel($reserva, $request->user());
        } catch (CancellationTooLate $e) {
            return $request->expectsJson()
                ? response()->json(['message' => $e->getMessage()], 422)
                : redirect()->route('reservas.index')->with('error', $e->getMessage());
        }

        return $request->expectsJson()
            ? response()->json($this->resumen($reserva))
            : redirect()->route('reservas.index')->with('status', 'Tu reserva fue cancelada.');
    }

    /** @return array<string, mixed> */
    private function resumen(Reserva $reserva): array
    {
        return [
            'id' => $reserva->id,
            'estado' => $reserva->estado->codigo,
            'mesa_id' => $reserva->mesa_id,
            'turno_id' => $reserva->turno_id,
            'fecha' => $reserva->fecha_reserva->toDateString(),
            'personas' => $reserva->personas,
        ];
    }
}
