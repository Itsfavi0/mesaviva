<?php

namespace App\Http\Controllers;

use App\Models\Reserva;
use App\Models\Turno;
use App\Services\AvailabilityService;
use App\Services\ReservationService;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Vista y acciones del personal. La mesa no guarda estado: lo que cambia es la reserva
 * (confirmada → sentada, o → no presentada) y el color de la mesa se deriva de ella.
 */
class StaffTableController extends Controller
{
    public function __construct(private ReservationService $reservas) {}

    /** Las mesas de hoy, agrupadas por piso, para un turno (por defecto el que está en curso). */
    public function index(Request $request, AvailabilityService $disponibilidad): View
    {
        $datos = $request->validate([
            'turno_id' => ['nullable', 'integer'],
        ]);

        $turnos = Turno::where('activo', true)->orderBy('hora_inicio')->get();
        $turno = $turnos->firstWhere('id', $datos['turno_id'] ?? null) ?? $this->turnoPorDefecto($turnos);
        $hoy = CarbonImmutable::now()->startOfDay();

        // Buscar a un cliente por su nombre: se escribe «Ana» y aparecen sus reservas de hoy con el botón de sentarla.
        [$buscar, $resultados, $avisoBusqueda] = $this->buscar($request, $disponibilidad, $hoy);

        return view('staff.mesas', [
            'hoy' => $hoy,
            'buscar' => $buscar,
            'resultados' => $resultados,
            'avisoBusqueda' => $avisoBusqueda,
            'turnos' => $turnos,
            'turno' => $turno,
            // «No se presentó» solo tiene sentido cuando el turno ya empezó (ReservationService lo exige también).
            'turnoIniciado' => $turno !== null && CarbonImmutable::now()->format('H:i:s') >= $turno->hora_inicio,
            'pisos' => $turno === null
                ? collect()
                : $disponibilidad->forStaff($hoy, $turno)->groupBy('piso')->sortKeys(),
        ]);
    }

    public function sentar(Request $request, Reserva $reserva): JsonResponse|RedirectResponse
    {
        return $this->aplicar($request, fn () => $this->reservas->seat($reserva), 'Reserva sentada.');
    }

    public function noPresentado(Request $request, Reserva $reserva): JsonResponse|RedirectResponse
    {
        return $this->aplicar($request, fn () => $this->reservas->markNoShow($reserva), 'Reserva marcada como no presentada.');
    }

    /**
     * Lo que se escribió en el buscador, sus resultados y el aviso si no se pudo buscar. Cualquiera puede escribir
     * lo que quiera en la dirección: un arreglo (`?buscar[]=x`) se ignora y el texto se recorta a 60 letras.
     *
     * @return array{0: string, 1: ?Collection, 2: ?string} texto, resultados (`null` si no se buscó) y aviso
     */
    private function buscar(Request $request, AvailabilityService $disponibilidad, CarbonImmutable $hoy): array
    {
        $texto = $request->query('buscar');
        $buscar = is_string($texto) ? mb_substr(trim((string) preg_replace('/\s+/u', ' ', $texto)), 0, 60) : '';

        if ($buscar === '') {
            return ['', null, null];
        }

        if (mb_strlen($buscar) < 2) {
            return [$buscar, null, 'Escribe al menos 2 letras del nombre.'];
        }

        return [$buscar, $disponibilidad->buscarReservas($hoy, $buscar), null];
    }

    /**
     * A dónde volver después de sentar, marcar o terminar: a «Mesas de hoy», con la misma búsqueda y el mismo turno
     * que la persona tenía abiertos (los formularios los mandan escondidos). Solo se aceptan texto corto y un número:
     * lo demás se ignora, y la dirección siempre es la de esta pantalla.
     */
    private function volverA(Request $request): string
    {
        $buscar = $request->input('buscar');
        $turno = $request->input('turno_id');

        return route('mesas.index', array_filter([
            'buscar' => is_string($buscar) && trim($buscar) !== '' ? mb_substr(trim($buscar), 0, 60) : null,
            'turno_id' => (is_int($turno) || (is_string($turno) && ctype_digit($turno))) ? (int) $turno : null,
        ], fn ($valor) => $valor !== null));
    }

    /** Cierra la visita de una mesa sentada, sin cobrar. Con los pedidos prendidos no existe: la cierra el cobro. */
    public function terminar(Request $request, Reserva $reserva): JsonResponse|RedirectResponse
    {
        abort_if(config('mesaviva.pedidos'), 404);

        return $this->aplicar($request, fn () => $this->reservas->complete($reserva), 'Visita terminada.');
    }

    /**
     * Ejecuta la acción y la traduce a la respuesta: JSON para JavaScript, redirección para un formulario.
     * `DomainException` significa que la reserva ya no está en el estado esperado (confirmada o sentada): es un conflicto (409).
     */
    private function aplicar(Request $request, callable $accion, string $mensaje): JsonResponse|RedirectResponse
    {
        try {
            $reserva = $accion();
        } catch (DomainException $e) {
            return $request->expectsJson()
                ? response()->json(['message' => $e->getMessage()], 409)
                : redirect($this->volverA($request))->with('error', $e->getMessage());
        }

        return $request->expectsJson()
            ? response()->json(['id' => $reserva->id, 'estado' => $reserva->estado->codigo])
            : redirect($this->volverA($request))->with('status', $mensaje);
    }

    /**
     * El turno que está en curso; si no hay uno, el próximo de hoy; y si ya pasaron todos, el último.
     *
     * @param  Collection<int, Turno>  $turnos
     */
    private function turnoPorDefecto(Collection $turnos): ?Turno
    {
        $ahora = CarbonImmutable::now()->format('H:i:s');

        return $turnos->first(fn (Turno $t) => $t->hora_inicio <= $ahora && $ahora < $t->hora_fin)
            ?? $turnos->first(fn (Turno $t) => $t->hora_inicio > $ahora)
            ?? $turnos->last();
    }
}
