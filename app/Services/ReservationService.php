<?php

namespace App\Services;

use App\Exceptions\Reservation\CancellationTooLate;
use App\Exceptions\Reservation\InvalidPartySize;
use App\Exceptions\Reservation\OutsideBookingWindow;
use App\Exceptions\Reservation\RestaurantClosed;
use App\Exceptions\Reservation\TableAlreadyBooked;
use App\Exceptions\Reservation\TooManyActiveReservations;
use App\Exceptions\Reservation\UserAlreadyBooked;
use App\Models\DiaAtencion;
use App\Models\EstadoReserva;
use App\Models\Mesa;
use App\Models\Reserva;
use App\Models\Turno;
use App\Models\User;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Reglas de negocio de las reservas. Los controladores solo llaman a estos métodos.
 */
class ReservationService
{
    /** Hasta cuántos días hacia adelante se puede reservar. */
    public const DIAS_MAXIMOS_ADELANTE = 30;

    /** Con cuántas horas de margen antes del turno puede cancelar un cliente. */
    public const HORAS_MINIMAS_PARA_CANCELAR = 2;

    /** Nombre del índice único de la base que impide dos reservas activas en la misma mesa, fecha y turno. */
    private const INDICE_SIN_CHOQUES = 'reservas_sin_choques_unique';

    /** Nombre del índice único que impide dos reservas activas del mismo cliente en la misma fecha y turno. */
    private const INDICE_UN_CLIENTE_POR_TURNO = 'reservas_un_cliente_por_turno_unique';

    /**
     * ¿Se puede reservar ese turno ese día? Lanza `OutsideBookingWindow` (la fecha ya pasó, el turno ya empezó o está
     * más allá de los días permitidos) o `RestaurantClosed` (el local no atiende ese día). Lo comparte la lista de espera.
     */
    public function ensureBookable(Turno $turno, CarbonImmutable $date): void
    {
        $this->verificarVentana($turno, $date);
        $this->verificarDiaAbierto($date);
    }

    /** Lo mismo que `ensureBookable`, pero responde sí o no en vez de lanzar. */
    public function isBookable(Turno $turno, CarbonImmutable $date): bool
    {
        try {
            $this->ensureBookable($turno, $date);
        } catch (OutsideBookingWindow|RestaurantClosed) {
            return false;
        }

        return true;
    }

    public function book(User $user, Mesa $mesa, Turno $turno, CarbonImmutable $date, int $personas): Reserva
    {
        $this->ensureBookable($turno, $date);

        // Cada mesa admite desde «capacidad menos 1» hasta su capacidad (ver Mesa::admite).
        if (! $mesa->admite($personas)) {
            throw InvalidPartySize::paraMesa($mesa);
        }

        // Se bloquea la fila del cliente mientras se cuentan y se crean sus reservas: dos peticiones suyas a la vez
        // no pueden pasarse del tope (la segunda espera y vuelve a contar).
        return DB::transaction(function () use ($user, $mesa, $turno, $date, $personas) {
            User::whereKey($user->id)->lockForUpdate()->first();

            // Un cliente, una reserva activa por fecha y turno. Esta comprobación da el error amable;
            // el índice único de la base lo garantiza aunque dos peticiones lleguen a la vez.
            $yaTiene = Reserva::where('user_id', $user->id)
                ->where('fecha_reserva', $date->toDateString())
                ->where('turno_id', $turno->id)
                ->where('activa', 1)
                ->exists();

            if ($yaTiene) {
                throw new UserAlreadyBooked;
            }

            $this->verificarTope($user);

            try {
                $reserva = Reserva::create([
                    'user_id' => $user->id,
                    'mesa_id' => $mesa->id,
                    'turno_id' => $turno->id,
                    'fecha_reserva' => $date->toDateString(),
                    'personas' => $personas,
                    'estado_id' => $this->estadoId('confirmada'),
                    'activa' => 1,
                ])->load('estado');
            } catch (QueryException $e) {
                // Solo el choque de un índice único de reservas tiene significado de negocio.
                // Cualquier otro error de la base (clave foránea, CHECK...) se deja pasar tal cual.
                if ($this->violaElIndice($e, self::INDICE_SIN_CHOQUES)) {
                    throw new TableAlreadyBooked(previous: $e);
                }

                if ($this->violaElIndice($e, self::INDICE_UN_CLIENTE_POR_TURNO)) {
                    throw new UserAlreadyBooked(previous: $e);
                }

                throw $e;
            }

            // Si el cliente esperaba una mesa en este turno, su espera termina: ya reservó.
            app(WaitlistService::class)->resolveOnBooking($user, $turno, $date);

            return $reserva;
        });
    }

    /** El cliente no puede pasar del máximo de reservas pendientes (confirmadas, de hoy en adelante). */
    private function verificarTope(User $user): void
    {
        if ($this->alcanzoElTope($user)) {
            throw new TooManyActiveReservations((int) config('mesaviva.max_reservas_activas'));
        }
    }

    /** ¿Ya tiene el máximo de reservas pendientes? Con el tope en 0 no hay límite. La lista de espera lo usa para no avisar a quien no podría reservar. */
    public function alcanzoElTope(User $user): bool
    {
        $maximo = (int) config('mesaviva.max_reservas_activas');

        $pendientes = Reserva::where('user_id', $user->id)
            ->where('activa', 1)
            ->where('fecha_reserva', '>=', CarbonImmutable::today()->toDateString())
            ->where('estado_id', $this->estadoId('confirmada'))
            ->count();

        return $maximo > 0 && $pendientes >= $maximo;
    }

    public function cancel(Reserva $reserva, User $actor): Reserva
    {
        $esAdministrador = $actor->esAdministrador();

        if ($reserva->user_id !== $actor->id && ! $esAdministrador) {
            throw new AuthorizationException('Solo quien hizo la reserva puede cancelarla.');
        }

        if ($reserva->estado->codigo !== 'confirmada') {
            throw new CancellationTooLate;
        }

        // El administrador puede cancelar en cualquier momento (por ejemplo, el mismo día).
        if (! $esAdministrador) {
            $limite = $this->inicioDelTurno($reserva->turno, $reserva->fecha_reserva->toImmutable())
                ->subHours(self::HORAS_MINIMAS_PARA_CANCELAR);

            if (CarbonImmutable::now()->greaterThan($limite)) {
                throw new CancellationTooLate;
            }
        }

        if (! $this->cambiarDesdeConfirmada($reserva, 'cancelada', ['activa' => null])) {
            throw new CancellationTooLate;
        }

        $this->avisarALaLista($reserva);

        return $this->recargar($reserva);
    }

    public function seat(Reserva $reserva): Reserva
    {
        $this->exigirConfirmada($reserva, 'sentarse');
        $this->exigirDeHoy($reserva, 'Solo se puede sentar una reserva de hoy.');

        if (! $this->cambiarDesdeConfirmada($reserva, 'sentada', ['hora_llegada' => now()])) {
            throw $this->yaNoEstaConfirmada('sentarse');
        }

        return $this->recargar($reserva);
    }

    /**
     * La visita terminó: `sentada` → `completada`, sin cobrar. Es lo que usa el personal cuando los pedidos están
     * apagados (con ellos prendidos, `TicketService::pay` hace el mismo cambio al cobrar). La reserva sigue con
     * `activa = 1`: la mesa queda ocupada hasta que termine el turno, como al pagar.
     *
     * Es un UPDATE condicionado (`WHERE estado = sentada`): una copia vieja de la reserva no la completa dos veces.
     *
     * @throws DomainException si la reserva no está sentada
     */
    public function complete(Reserva $reserva): Reserva
    {
        $filas = Reserva::whereKey($reserva->getKey())
            ->where('estado_id', $this->estadoId('sentada'))
            ->update(['estado_id' => $this->estadoId('completada')]);

        if ($filas !== 1) {
            throw new DomainException('Solo una reserva sentada puede terminar su visita.');
        }

        return $this->recargar($reserva);
    }

    /**
     * Cierra las reservas de los días que ya pasaron (antes de `$hoy`, por defecto hoy en Lima) cuando el personal dejó
     * la reserva abierta: las confirmadas que nunca llegaron pasan a `no_presentado` (y liberan su lugar, como en
     * `markNoShow`) y las sentadas a `completada`. Hoy y el futuro no se tocan: el día todavía no termina.
     *
     * Con los pedidos prendidos (config/mesaviva.php) las sentadas se dejan como están: todavía tienen una cuenta que
     * cobrar y solo el cobro las cierra.
     *
     * Son `UPDATE` condicionados por estado, así que se puede repetir sin cambiar nada y no pisa a quien cambió una
     * reserva mientras tanto.
     *
     * @return array{completadas: int, no_presentadas: int}
     */
    public function closePastDays(?CarbonImmutable $hoy = null): array
    {
        $fecha = ($hoy ?? CarbonImmutable::today())->toDateString();

        $noPresentadas = Reserva::where('fecha_reserva', '<', $fecha)
            ->where('estado_id', $this->estadoId('confirmada'))
            ->update(['estado_id' => $this->estadoId('no_presentado'), 'activa' => null]);

        $completadas = config('mesaviva.pedidos') ? 0 : Reserva::where('fecha_reserva', '<', $fecha)
            ->where('estado_id', $this->estadoId('sentada'))
            ->update(['estado_id' => $this->estadoId('completada')]);

        return ['completadas' => $completadas, 'no_presentadas' => $noPresentadas];
    }

    /**
     * «No se presentó» libera la mesa y no se puede deshacer, por eso solo se permite para una reserva
     * de hoy y cuando el turno ya empezó (decisión de Favio, 2026-12-02).
     */
    public function markNoShow(Reserva $reserva): Reserva
    {
        $this->exigirConfirmada($reserva, 'marcarse como no presentada');
        $this->exigirTurnoEnCurso($reserva);

        if (! $this->cambiarDesdeConfirmada($reserva, 'no_presentado', ['activa' => null])) {
            throw $this->yaNoEstaConfirmada('marcarse como no presentada');
        }

        return $this->recargar($reserva);
    }

    private function verificarVentana(Turno $turno, CarbonImmutable $date): void
    {
        $ahora = CarbonImmutable::now();

        // Cubre las fechas pasadas y también un turno de hoy que ya empezó.
        if ($this->inicioDelTurno($turno, $date)->lessThanOrEqualTo($ahora)) {
            throw new OutsideBookingWindow;
        }

        if ($date->toDateString() > $ahora->addDays(self::DIAS_MAXIMOS_ADELANTE)->toDateString()) {
            throw new OutsideBookingWindow;
        }
    }

    private function verificarDiaAbierto(CarbonImmutable $date): void
    {
        // Si el día no está configurado, se trata como cerrado.
        if (! DiaAtencion::estaAbierto($date)) {
            throw new RestaurantClosed;
        }
    }

    private function inicioDelTurno(Turno $turno, CarbonImmutable $date): CarbonImmutable
    {
        return CarbonImmutable::parse(
            $date->toDateString().' '.$turno->hora_inicio,
            config('app.timezone'),
        );
    }

    private function exigirConfirmada(Reserva $reserva, string $accion): void
    {
        if ($reserva->estado->codigo !== 'confirmada') {
            throw $this->yaNoEstaConfirmada($accion);
        }
    }

    private function yaNoEstaConfirmada(string $accion): DomainException
    {
        return new DomainException("Solo una reserva confirmada puede {$accion}.");
    }

    /**
     * Sentar o marcar una reserva de otro día la dejaría «sentada» o «no presentada» sin que nadie pueda cancelarla ni
     * cerrarla (la pantalla del personal solo muestra las de hoy).
     */
    private function exigirDeHoy(Reserva $reserva, string $mensaje): void
    {
        if ($reserva->fecha_reserva->toDateString() !== CarbonImmutable::now()->toDateString()) {
            throw new DomainException($mensaje);
        }
    }

    private function exigirTurnoEnCurso(Reserva $reserva): void
    {
        $ahora = CarbonImmutable::now();

        $this->exigirDeHoy($reserva, 'Solo se puede marcar «no se presentó» una reserva de hoy.');

        if ($ahora->lessThan($this->inicioDelTurno($reserva->turno, $reserva->fecha_reserva->toImmutable()))) {
            throw new DomainException('Solo se puede marcar «no se presentó» cuando el turno ya empezó.');
        }
    }

    /**
     * Cambia el estado y los demás campos en UN solo UPDATE (para que la reserva nunca quede, por
     * ejemplo, «cancelada» pero todavía bloqueando la mesa) y SOLO si en la base sigue «confirmada».
     *
     * Esa condición evita la carrera: si dos personas actúan a la vez con la pantalla abierta, el
     * segundo UPDATE no encuentra ninguna fila confirmada y no escribe nada. Sin la condición, el
     * último en escribir podía dejar «sentada» con `activa = NULL`: mesa libre con gente sentada.
     *
     * @param  array<string, mixed>  $cambios
     * @return bool `true` si se cambió la reserva, `false` si ya no estaba confirmada
     */
    private function cambiarDesdeConfirmada(Reserva $reserva, string $codigo, array $cambios): bool
    {
        $filas = Reserva::whereKey($reserva->getKey())
            ->where('estado_id', $this->estadoId('confirmada'))
            ->update(['estado_id' => $this->estadoId($codigo)] + $cambios);

        return $filas === 1;
    }

    /**
     * La mesa quedó libre: la lista de espera avisa al primero al que le sirve. Se llama cuando la cancelación ya se
     * guardó, y un fallo al avisar solo se registra: nunca debe deshacer ni bloquear la cancelación de quien canceló.
     * (Se resuelve con `app()` al usarlo, no en el constructor: así `new ReservationService` sigue valiendo.)
     */
    private function avisarALaLista(Reserva $cancelada): void
    {
        try {
            app(WaitlistService::class)->notifyOnCancellation($cancelada);
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function recargar(Reserva $reserva): Reserva
    {
        return $reserva->refresh()->load('estado');
    }

    private function estadoId(string $codigo): int
    {
        return EstadoReserva::where('codigo', $codigo)->firstOrFail()->id;
    }

    /** ¿El error es un «valor duplicado» (1062) de ese índice único en particular? */
    private function violaElIndice(QueryException $e, string $indice): bool
    {
        return ($e->errorInfo[1] ?? null) === 1062
            && str_contains($e->getMessage(), $indice);
    }
}
