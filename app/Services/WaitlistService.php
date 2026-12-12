<?php

namespace App\Services;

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
     * @throws NoTableFits                                       ninguna mesa admite a un grupo de ese tamaño
     * @throws TableStillAvailable                               todavía hay una mesa libre: debe reservar
     * @throws AlreadyOnWaitlist                                 ya está en la lista de ese turno
     */
    public function join(User $user, Turno $turno, CarbonImmutable $fecha, int $personas): ListaEspera
    {
        $this->reservas->ensureBookable($turno, $fecha);

        $yaTiene = Reserva::where('user_id', $user->id)
            ->where('fecha_reserva', $fecha->toDateString())
            ->where('turno_id', $turno->id)
            ->where('activa', 1)
            ->exists();

        if ($yaTiene) {
            throw new UserAlreadyBooked;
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
            return ListaEspera::create([
                'user_id' => $user->id,
                'turno_id' => $turno->id,
                'fecha_reserva' => $fecha->toDateString(),
                'personas' => $personas,
                'estado' => 'esperando',
                'activa' => 1,
            ]);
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
}
