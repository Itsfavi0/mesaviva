<?php

namespace App\Services;

use App\Exceptions\Local\LocalChangeBlocked;
use App\Models\DiaAtencion;
use App\Models\Mesa;
use App\Models\Reserva;
use App\Models\Turno;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Reglas para cambiar el local (mesas, turnos y días de atención).
 *
 * Idea central: el administrador no puede cambiar algo «debajo» de una reserva que ya depende de eso. Si
 * desactivara una mesa con reservas, esas reservas desaparecerían de «Mesas de hoy» y nadie podría sentarlas.
 * Por eso se bloquea mientras haya reservas PENDIENTES (confirmadas o sentadas, de hoy en adelante;
 * ver Reserva::scopePendientes). Hay que cancelarlas, o esperar a que termine el servicio si están sentadas.
 *
 * Limitación conocida: estas reglas leen y después escriben sin bloquear la fila. Si un cliente reserva en el
 * mismo instante (cuestión de milisegundos) en que el administrador desactiva esa mesa, la reserva podría
 * quedar en una mesa inactiva. Se dejó así a propósito (decisión de Favio, 2026-12-02); la solución completa
 * sería una transacción con `lockForUpdate` tanto aquí como en ReservationService::book.
 */
class LocalService
{
    /**
     * @param  array<string, mixed>  $datos  ya validados
     */
    public function actualizarMesa(Mesa $mesa, array $datos): Mesa
    {
        $pendientes = $mesa->reservas()->pendientes()->with('estado')->get();

        if ($mesa->activa && ! $datos['activa'] && $pendientes->isNotEmpty()) {
            throw new LocalChangeBlocked('activa', "No se puede desactivar la mesa: tiene {$this->cuantas($pendientes->count())}. {$this->queHacer($pendientes)}");
        }

        // La capacidad define cuántas personas admite la mesa; las reservas pendientes deben seguir encajando.
        if ((int) $datos['capacidad'] !== $mesa->capacidad) {
            $conLaNueva = new Mesa(['capacidad' => (int) $datos['capacidad']]);
            $noEncajan = $pendientes->reject(fn (Reserva $reserva) => $conLaNueva->admite($reserva->personas));

            if ($noEncajan->isNotEmpty()) {
                throw new LocalChangeBlocked('capacidad', "Con esa capacidad la mesa admitiría {$conLaNueva->rangoDePersonas()} y {$this->cuantas($noEncajan->count())} ya no encajaría. {$this->queHacer($noEncajan)}");
            }
        }

        $mesa->update($datos);

        return $mesa;
    }

    public function eliminarMesa(Mesa $mesa): void
    {
        // Cuenta TODAS las reservas (también canceladas y pasadas): son historial y la clave foránea las protege.
        if ($mesa->reservas()->exists()) {
            throw new LocalChangeBlocked('mesa', "La mesa {$mesa->numero} tiene reservas, aunque sean antiguas o canceladas: no se puede borrar, pero sí desactivar.");
        }

        $mesa->delete();
    }

    /**
     * @param  array<string, mixed>  $datos  ya validados (las horas llegan como «19:00»)
     */
    public function actualizarTurno(Turno $turno, array $datos): Turno
    {
        $pendientes = $turno->reservas()->pendientes()->with('estado')->get();

        if ($pendientes->isNotEmpty()) {
            if ($turno->activo && ! $datos['activo']) {
                throw new LocalChangeBlocked('activo', "No se puede desactivar el turno: tiene {$this->cuantas($pendientes->count())}. {$this->queHacer($pendientes)}");
            }

            // Mover la hora de inicio cambiaría, en silencio, la hora de todas esas reservas.
            if (substr($turno->hora_inicio, 0, 5) !== substr($datos['hora_inicio'], 0, 5)) {
                throw new LocalChangeBlocked('hora_inicio', "No se puede cambiar la hora de inicio: el turno tiene {$this->cuantas($pendientes->count())} a la hora actual. {$this->queHacer($pendientes)}");
            }
        }

        $turno->update($datos);

        return $turno;
    }

    public function eliminarTurno(Turno $turno): void
    {
        if ($turno->reservas()->exists()) {
            throw new LocalChangeBlocked('turno', "El turno «{$turno->nombre}» tiene reservas, aunque sean antiguas o canceladas: no se puede borrar, pero sí desactivar.");
        }

        $turno->delete();
    }

    /**
     * Guarda qué días de la semana abre el local. Revisa todos antes de guardar nada: si uno está bloqueado,
     * no se guarda ninguno.
     *
     * @param  array<int, bool>  $abiertos  dia_semana (0 = domingo) => abierto
     */
    public function guardarDias(array $abiertos): void
    {
        $dias = DiaAtencion::orderBy('dia_semana')->get();

        foreach ($dias as $dia) {
            if (! $dia->abierto || ($abiertos[$dia->dia_semana] ?? false)) {
                continue;   // solo importa cerrar un día que estaba abierto
            }

            // DAYOFWEEK de MySQL va de 1 (domingo) a 7 (sábado): `dia_semana + 1`.
            $pendientes = Reserva::pendientes()
                ->whereRaw('DAYOFWEEK(fecha_reserva) = ?', [$dia->dia_semana + 1])
                ->with('estado')
                ->get();

            if ($pendientes->isNotEmpty()) {
                throw new LocalChangeBlocked('abierto', "No se puede cerrar el {$dia->nombre()}: hay {$this->cuantas($pendientes->count())} en un {$dia->nombre()}. {$this->queHacer($pendientes)}");
            }
        }

        DB::transaction(function () use ($dias, $abiertos) {
            foreach ($dias as $dia) {
                $dia->update(['abierto' => (bool) ($abiertos[$dia->dia_semana] ?? false)]);
            }
        });
    }

    /** «1 reserva pendiente», «3 reservas pendientes». */
    private function cuantas(int $n): string
    {
        return $n === 1 ? '1 reserva pendiente' : "{$n} reservas pendientes";
    }

    /**
     * Qué puede hacer el administrador para salir del bloqueo. Una reserva sentada no se cancela: hay gente
     * comiendo, así que se espera a que termine el servicio.
     *
     * @param  Collection<int, Reserva>  $reservas  con su estado cargado
     */
    private function queHacer(Collection $reservas): string
    {
        if (! $reservas->contains(fn (Reserva $reserva) => $reserva->estado->codigo === 'sentada')) {
            return 'Cancélalas antes.';
        }

        // Con los pedidos apagados nada cierra la visita sola: la cierra el personal con «Terminó» (o, al día siguiente, el cierre de días).
        return config('mesaviva.pedidos')
            ? 'Hay una reserva sentada: espera a que termine el servicio (y cancela las demás).'
            : 'Hay una reserva sentada: cuando el cliente se vaya, pulsa «Terminó» en «Mesas de hoy» (y cancela las demás).';
    }
}
