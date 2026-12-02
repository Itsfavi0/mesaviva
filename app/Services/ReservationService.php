<?php

namespace App\Services;

use App\Exceptions\Reservation\CancellationTooLate;
use App\Exceptions\Reservation\InvalidPartySize;
use App\Exceptions\Reservation\OutsideBookingWindow;
use App\Exceptions\Reservation\RestaurantClosed;
use App\Exceptions\Reservation\TableAlreadyBooked;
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

    public function book(User $user, Mesa $mesa, Turno $turno, CarbonImmutable $date, int $personas): Reserva
    {
        $this->verificarVentana($turno, $date);
        $this->verificarDiaAbierto($date);

        // Cada mesa admite desde «capacidad menos 1» hasta su capacidad (ver Mesa::admite).
        if (! $mesa->admite($personas)) {
            throw InvalidPartySize::paraMesa($mesa);
        }

        try {
            return Reserva::create([
                'user_id' => $user->id,
                'mesa_id' => $mesa->id,
                'turno_id' => $turno->id,
                'fecha_reserva' => $date->toDateString(),
                'personas' => $personas,
                'estado_id' => $this->estadoId('confirmada'),
                'activa' => 1,
            ])->load('estado');
        } catch (QueryException $e) {
            // Solo el choque del índice único significa «mesa ya reservada».
            // Cualquier otro error de la base (clave foránea, CHECK...) se deja pasar tal cual.
            if ($this->esChoqueDeReserva($e)) {
                throw new TableAlreadyBooked(previous: $e);
            }

            throw $e;
        }
    }

    public function cancel(Reserva $reserva, User $actor): Reserva
    {
        $esAdministrador = $actor->rol?->codigo === 'administrador';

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

        return $this->cambiarEstado($reserva, 'cancelada', ['activa' => null]);
    }

    public function seat(Reserva $reserva): Reserva
    {
        $this->exigirConfirmada($reserva, 'sentarse');

        return $this->cambiarEstado($reserva, 'sentada', ['hora_llegada' => now()]);
    }

    public function markNoShow(Reserva $reserva): Reserva
    {
        $this->exigirConfirmada($reserva, 'marcarse como no presentada');

        return $this->cambiarEstado($reserva, 'no_presentado', ['activa' => null]);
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
        $abierto = DiaAtencion::where('dia_semana', $date->dayOfWeek)->value('abierto');

        // Si el día no está configurado, se trata como cerrado.
        if (! $abierto) {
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
            throw new DomainException("Solo una reserva confirmada puede {$accion}.");
        }
    }

    /**
     * Cambia el estado y los demás campos en UN solo UPDATE, para que la reserva
     * nunca quede, por ejemplo, «cancelada» pero todavía bloqueando la mesa.
     *
     * @param  array<string, mixed>  $cambios
     */
    private function cambiarEstado(Reserva $reserva, string $codigo, array $cambios): Reserva
    {
        $reserva->update(['estado_id' => $this->estadoId($codigo)] + $cambios);

        return $reserva->refresh()->load('estado');
    }

    private function estadoId(string $codigo): int
    {
        return EstadoReserva::where('codigo', $codigo)->firstOrFail()->id;
    }

    private function esChoqueDeReserva(QueryException $e): bool
    {
        return ($e->errorInfo[1] ?? null) === 1062
            && str_contains($e->getMessage(), self::INDICE_SIN_CHOQUES);
    }
}
