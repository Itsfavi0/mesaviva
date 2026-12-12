<?php

namespace App\Services;

use App\Exceptions\Reservation\TooManyActiveReservations;
use App\Exceptions\Reservation\UserAlreadyBooked;
use App\Exceptions\Waitlist\AlreadyOnWaitlist;
use App\Exceptions\Waitlist\NoTableFits;
use App\Exceptions\Waitlist\TableStillAvailable;
use App\Models\ListaEspera;
use App\Models\Reserva;
use App\Models\Turno;
use App\Models\User;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Collection;

/**
 * Reglas de la lista de espera de los turnos llenos. Los controladores solo llaman a estos métodos.
 */
class WaitlistService
{
    /** Nombre del índice único que impide dos esperas vivas del mismo cliente en la misma fecha y turno. */
    private const INDICE_UNA_VIVA = 'lista_espera_una_viva_unique';

    public function __construct(
        private AvailabilityService $disponibilidad,
        private ReservationService $reservas,
    ) {}

    /**
     * Anota al cliente en la lista de espera de una fecha y turno llenos para su grupo.
     *
     * @throws \App\Exceptions\Reservation\OutsideBookingWindow  la fecha ya pasó, el turno ya empezó o está muy lejos
     * @throws \App\Exceptions\Reservation\RestaurantClosed      el local no atiende ese día
     * @throws UserAlreadyBooked                                 ya tiene una reserva en ese turno
     * @throws TooManyActiveReservations                         ya tiene el máximo de reservas pendientes
     * @throws NoTableFits                                       ninguna mesa admite a un grupo de ese tamaño
     * @throws TableStillAvailable                               todavía hay una mesa libre: debe reservar
     * @throws AlreadyOnWaitlist                                 ya está en la lista de ese turno
     */
    public function join(User $user, Turno $turno, CarbonImmutable $fecha, int $personas): ListaEspera
    {
        $this->reservas->ensureBookable($turno, $fecha);

        if ($this->tieneReservaEnElTurno($user->id, $fecha, $turno->id)) {
            throw new UserAlreadyBooked;
        }

        // Quien ya tiene su máximo de reservas pendientes no podría reservar la mesa que se libere: no entra en la fila.
        if ($this->reservas->alcanzoElTope($user)) {
            throw new TooManyActiveReservations((int) config('mesaviva.max_reservas_activas'));
        }

        $estados = $this->disponibilidad->forSlot($fecha, $turno, $personas)->pluck('estado');

        // Sin ninguna mesa que admita al grupo (o sin mesas), esperar no serviría nunca.
        if ($estados->every(fn (string $estado) => $estado === 'no_cabe')) {
            throw new NoTableFits;
        }

        if ($estados->contains('libre')) {
            throw new TableStillAvailable;
        }

        try {
            return DB::transaction(function () use ($user, $turno, $fecha, $personas) {
                // Una espera ya avisada se usó una vez: si la mesa se la llevó otra persona, volver a anotarse cierra la vieja
                // y arma una nueva al final de la fila. (Una `esperando` no se toca: choca con el índice único.)
                ListaEspera::where('user_id', $user->id)
                    ->where('turno_id', $turno->id)
                    ->where('fecha_reserva', $fecha->toDateString())
                    ->where('estado', 'avisada')
                    ->where('activa', 1)
                    ->update(['estado' => 'cancelada', 'activa' => null]);

                return ListaEspera::create([
                    'user_id' => $user->id,
                    'turno_id' => $turno->id,
                    'fecha_reserva' => $fecha->toDateString(),
                    'personas' => $personas,
                    'estado' => 'esperando',
                    'activa' => 1,
                ]);
            });
        } catch (QueryException $e) {
            if (($e->errorInfo[1] ?? null) === 1062 && str_contains($e->getMessage(), self::INDICE_UNA_VIVA)) {
                throw new AlreadyOnWaitlist(previous: $e);
            }

            throw $e;
        }
    }

    /**
     * El cliente sale de la lista. Solo su dueño; es un UPDATE condicionado (`activa = 1`), así una espera ya cerrada
     * (atendida o cancelada) no se vuelve a tocar.
     *
     * @throws AuthorizationException si la espera es de otro cliente
     * @throws DomainException        si la espera ya terminó
     */
    public function leave(ListaEspera $espera, User $actor): ListaEspera
    {
        if ($espera->user_id !== $actor->id) {
            throw new AuthorizationException('Solo quien se anotó puede salir de la lista.');
        }

        $filas = ListaEspera::whereKey($espera->getKey())
            ->where('activa', 1)
            ->update(['estado' => 'cancelada', 'activa' => null]);

        if ($filas !== 1) {
            throw new DomainException('Esa espera ya terminó.');
        }

        return $espera->refresh();
    }

    /**
     * Se canceló una reserva: avisa al primero de la fila al que le sirve la mesa liberada. Recorre las esperas
     * `esperando` de esa fecha y turno por orden de llegada, se salta a quien no cabe en la mesa y a quien ya tiene
     * una reserva en el turno, y marca `avisada` a la primera con un UPDATE condicionado (`WHERE estado = 'esperando'`):
     * si otra cancelación se le adelantó, sigue con la siguiente. Avisa a UNA sola persona. Si el turno ya no se puede
     * reservar (por ejemplo, ya empezó), no avisa a nadie.
     */
    public function notifyOnCancellation(Reserva $cancelada): ?ListaEspera
    {
        $cancelada->loadMissing(['mesa', 'turno']);
        $fecha = $cancelada->fecha_reserva->toImmutable();

        if (! $this->reservas->isBookable($cancelada->turno, $fecha)) {
            return null;
        }

        $enLaFila = ListaEspera::where('estado', 'esperando')
            ->where('activa', 1)
            ->where('fecha_reserva', $fecha->toDateString())
            ->where('turno_id', $cancelada->turno_id)
            ->where('user_id', '!=', $cancelada->user_id)
            ->orderBy('id')
            ->get();

        foreach ($enLaFila as $espera) {
            // Se salta a quien no cabe en la mesa, ya tiene reserva en el turno o ya tiene su máximo de reservas pendientes
            // (no podría reservarla): el aviso es uno solo y no se desperdicia.
            if (
                ! $cancelada->mesa->admite($espera->personas)
                || $this->tieneReservaEnElTurno($espera->user_id, $fecha, $espera->turno_id)
                || $this->reservas->alcanzoElTope($espera->user)
            ) {
                continue;
            }

            $filas = ListaEspera::whereKey($espera->getKey())
                ->where('estado', 'esperando')
                ->update(['estado' => 'avisada', 'avisada_en' => now()]);

            if ($filas === 1) {
                return $espera->refresh();
            }
        }

        return null;
    }

    /**
     * El cliente reservó ese turno: sus esperas vivas de esa fecha y turno pasan a `atendida`.
     *
     * @return int cuántas esperas se cerraron
     */
    public function resolveOnBooking(User $user, Turno $turno, CarbonImmutable $fecha): int
    {
        return ListaEspera::where('user_id', $user->id)
            ->where('fecha_reserva', $fecha->toDateString())
            ->where('turno_id', $turno->id)
            ->where('activa', 1)
            ->update(['estado' => 'atendida', 'activa' => null]);
    }

    /**
     * Las esperas vivas del cliente (`esperando` o `avisada`), de hoy en adelante y cuyo turno todavía se puede
     * reservar, por fecha y hora de inicio, con su turno cargado.
     *
     * @return Collection<int, ListaEspera>
     */
    public function pendientesDe(User $user): Collection
    {
        return ListaEspera::vigentes()
            ->where('user_id', $user->id)
            ->with('turno')
            ->get()
            ->filter(fn (ListaEspera $espera) => $this->reservas->isBookable($espera->turno, $espera->fecha_reserva->toImmutable()))
            ->sortBy(fn (ListaEspera $espera) => $espera->fecha_reserva->toDateString().' '.$espera->turno->hora_inicio)
            ->values();
    }

    private function tieneReservaEnElTurno(int $userId, CarbonImmutable $fecha, int $turnoId): bool
    {
        return Reserva::where('user_id', $userId)
            ->where('fecha_reserva', $fecha->toDateString())
            ->where('turno_id', $turnoId)
            ->where('activa', 1)
            ->exists();
    }
}
