<?php

namespace App\Services;

use App\Exceptions\Local\LocalChangeBlocked;
use App\Models\DiaAtencion;
use App\Models\Mesa;
use App\Models\Reserva;
use App\Models\Turno;
use Illuminate\Support\Facades\DB;

/**
 * Reglas para cambiar el local (mesas, turnos y días de atención).
 *
 * Idea central: el administrador no puede cambiar algo «debajo» de una reserva que ya depende de eso. Si
 * desactivara una mesa con reservas, esas reservas desaparecerían de «Mesas de hoy» y nadie podría sentarlas.
 * Por eso se bloquea mientras haya reservas PENDIENTES (vivas y de hoy en adelante); hay que cancelarlas antes.
 */
class LocalService
{
    /**
     * @param  array<string, mixed>  $datos  ya validados
     */
    public function actualizarMesa(Mesa $mesa, array $datos): Mesa
    {
        $pendientes = $mesa->reservas()->pendientes()->get();

        if ($mesa->activa && ! $datos['activa'] && $pendientes->isNotEmpty()) {
            throw new LocalChangeBlocked('activa', "No se puede desactivar la mesa: tiene {$this->cuantas($pendientes->count())}. Cancélalas antes.");
        }

        // La capacidad define cuántas personas admite la mesa; las reservas pendientes deben seguir encajando.
        if ((int) $datos['capacidad'] !== $mesa->capacidad) {
            $conLaNueva = new Mesa(['capacidad' => (int) $datos['capacidad']]);
            $noEncajan = $pendientes->reject(fn (Reserva $reserva) => $conLaNueva->admite($reserva->personas));

            if ($noEncajan->isNotEmpty()) {
                throw new LocalChangeBlocked('capacidad', "Con esa capacidad la mesa admitiría {$conLaNueva->rangoDePersonas()} y {$this->cuantas($noEncajan->count())} ya no encajaría. Cancélalas o cámbialas antes.");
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
        $pendientes = $turno->reservas()->pendientes()->count();

        if ($pendientes > 0) {
            if ($turno->activo && ! $datos['activo']) {
                throw new LocalChangeBlocked('activo', "No se puede desactivar el turno: tiene {$this->cuantas($pendientes)}. Cancélalas antes.");
            }

            // Mover la hora de inicio cambiaría, en silencio, la hora de todas esas reservas.
            if (substr($turno->hora_inicio, 0, 5) !== substr($datos['hora_inicio'], 0, 5)) {
                throw new LocalChangeBlocked('hora_inicio', "No se puede cambiar la hora de inicio: el turno tiene {$this->cuantas($pendientes)} a la hora actual. Cancélalas antes.");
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
            $pendientes = Reserva::pendientes()->whereRaw('DAYOFWEEK(fecha_reserva) = ?', [$dia->dia_semana + 1])->count();

            if ($pendientes > 0) {
                throw new LocalChangeBlocked('abierto', "No se puede cerrar el {$dia->nombre()}: hay {$this->cuantas($pendientes)} en un {$dia->nombre()}. Cancélalas antes.");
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
}
