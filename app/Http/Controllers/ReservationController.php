<?php

namespace App\Http\Controllers;

use App\Exceptions\Reservation\CancellationTooLate;
use App\Exceptions\Reservation\InvalidPartySize;
use App\Exceptions\Reservation\OutsideBookingWindow;
use App\Exceptions\Reservation\RestaurantClosed;
use App\Exceptions\Reservation\TableAlreadyBooked;
use App\Exceptions\Reservation\TooManyActiveReservations;
use App\Exceptions\Reservation\UserAlreadyBooked;
use App\Http\Requests\StoreReservationRequest;
use App\Models\DiaAtencion;
use App\Models\ListaEspera;
use App\Models\Mesa;
use App\Models\Reserva;
use App\Models\Turno;
use App\Models\Zona;
use App\Services\ReservationService;
use App\Services\WaitlistService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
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

    /**
     * La página de reservar. Todo lo que el plano necesita saber al abrirse viaja en un solo
     * objeto JSON (`data-config`): el salón, los turnos, los días abiertos y la ventana de fechas.
     * Las mesas y su estado no van aquí: las pide el JavaScript a /reservas/disponibilidad.
     */
    public function create(Request $request, WaitlistService $lista): View
    {
        $hoy = CarbonImmutable::now();

        return view('reservas.create', ['configuracion' => [
            'salon' => config('salon'),
            'fotos_zonas' => $this->fotosDeZonas(),
            // Las esperas vivas del cliente (de turnos que todavía se pueden reservar): la página sabe así si ya está anotado.
            'esperas' => $lista->pendientesDe($request->user())->map(fn (ListaEspera $espera) => [
                'id' => $espera->id,
                'fecha' => $espera->fecha_reserva->toDateString(),
                'turno_id' => $espera->turno_id,
                'personas' => $espera->personas,
                'estado' => $espera->estado,
            ])->values(),
            'turnos' => Turno::where('activo', true)->orderBy('hora_inicio')->get()->map(fn (Turno $turno) => [
                'id' => $turno->id,
                'nombre' => $turno->nombre,
                'inicio' => substr($turno->hora_inicio, 0, 5),
                'fin' => substr($turno->hora_fin, 0, 5),
            ])->values(),
            // 0 = domingo ... 6 = sábado, igual que `getDay()` de JavaScript.
            'dias_abiertos' => DiaAtencion::where('abierto', true)->orderBy('dia_semana')->pluck('dia_semana')->values(),
            'fecha_minima' => $hoy->toDateString(),
            'fecha_maxima' => $hoy->addDays(ReservationService::DIAS_MAXIMOS_ADELANTE)->toDateString(),
            // Con la hora del servidor la página sabe qué turnos de hoy ya empezaron (el servidor lo vuelve a comprobar).
            'hora_actual' => $hoy->format('H:i'),
            // Rutas relativas: el navegador las pide al mismo sitio desde el que abrió la página.
            'urls' => [
                'disponibilidad' => route('reservas.disponibilidad', absolute: false),
                'reservar' => route('reservas.store', absolute: false),
                'mis_reservas' => route('reservas.index', absolute: false),
                // Anotarse (POST); para salir, la página pide DELETE a esta misma ruta con el id de la espera al final.
                'lista_espera' => route('espera.store', absolute: false),
            ],
        ]]);
    }

    /**
     * La foto de cada zona de la lista de mesas: public/images/zonas/{nombre-de-la-zona}.webp (por ejemplo `salon-privado.webp`).
     * Solo van las zonas que tienen su foto; una zona nueva sin foto se muestra sin imagen. Son rutas relativas, como las de `urls`.
     *
     * @return array<string, string>  nombre de la zona => ruta de su foto
     */
    private function fotosDeZonas(): array
    {
        $fotos = [];

        foreach (Zona::pluck('nombre') as $nombre) {
            $ruta = 'images/zonas/'.Str::slug($nombre).'.webp';

            if (is_file(public_path($ruta))) {
                $fotos[$nombre] = '/'.$ruta;
            }
        }

        return $fotos;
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
        } catch (InvalidPartySize|RestaurantClosed|OutsideBookingWindow|TooManyActiveReservations $e) {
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
