<?php

namespace App\Services;

use App\Models\DiaAtencion;
use App\Models\Mesa;
use App\Models\Reserva;
use App\Models\Turno;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Calcula el estado de cada mesa para un día y un turno.
 * Las mesas no guardan estado: se deriva de las reservas activas de ese turno.
 */
class AvailabilityService
{
    /**
     * Mapa del cliente: cada mesa activa con su estado para un grupo de `$personas`. Con `$personas = null`
     * no se mira el tamaño del grupo (el estado sale solo de las reservas, nunca `no_cabe`): es la vista general
     * del salón, como la del inicio del sitio.
     *
     * @return Collection<int, array{id: int, numero: int, zona: string, piso: int, capacidad: int, forma: string, pos_x: float, pos_z: float, estado: string}>
     */
    public function forSlot(CarbonImmutable $date, Turno $turno, ?int $personas): Collection
    {
        return $this->mesasDelTurno($date, $turno)->map(fn (Mesa $mesa) => [
            'id' => $mesa->id,
            'numero' => $mesa->numero,
            'zona' => $mesa->zona->nombre,
            'piso' => $mesa->piso,
            'capacidad' => $mesa->capacidad,
            'forma' => $mesa->forma,
            'pos_x' => $mesa->pos_x,
            'pos_z' => $mesa->pos_z,
            // Si el grupo no encaja en la mesa (es más grande que su capacidad o más chico que su
            // mínimo), ese estado manda sobre cualquier reserva.
            'estado' => ($personas === null || $mesa->admite($personas)) ? $this->estadoDe($mesa->reservas->first()) : 'no_cabe',
        ])->values();
    }

    /**
     * Vista del personal: cada mesa activa con su estado y la reserva que la ocupa.
     * No hay tamaño de grupo, así que nunca aparece `no_cabe`.
     *
     * @return Collection<int, array{id: int, numero: int, zona: string, piso: int, capacidad: int, estado: string, reserva: array{id: int, cliente: string, personas: int, estado: string, hora_llegada: ?string}|null}>
     */
    public function forStaff(CarbonImmutable $date, Turno $turno): Collection
    {
        return $this->mesasDelTurno($date, $turno, conCliente: true)->map(function (Mesa $mesa) {
            $reserva = $mesa->reservas->first();

            return [
                'id' => $mesa->id,
                'numero' => $mesa->numero,
                'zona' => $mesa->zona->nombre,
                'piso' => $mesa->piso,
                'capacidad' => $mesa->capacidad,
                'estado' => $this->estadoDe($reserva),
                'reserva' => $reserva === null ? null : [
                    'id' => $reserva->id,
                    'cliente' => $reserva->user->name,
                    'personas' => $reserva->personas,
                    'estado' => $reserva->estado->codigo,
                    'hora_llegada' => $reserva->hora_llegada?->format('H:i'),
                ],
            ];
        })->values();
    }

    /**
     * Cuántas mesas activas hay libres, reservadas y ocupadas en un turno. No hay tamaño de grupo: sirve
     * para contar «cuánto queda» en general (por ejemplo, el inicio del sitio).
     *
     * @return array{libres: int, apartadas: int, ocupadas: int, total: int}
     */
    public function resumen(CarbonImmutable $date, Turno $turno): array
    {
        $estados = $this->mesasDelTurno($date, $turno)->map(fn (Mesa $mesa) => $this->estadoDe($mesa->reservas->first()));

        return [
            'libres' => $estados->where(fn (string $estado) => $estado === 'libre')->count(),
            'apartadas' => $estados->where(fn (string $estado) => $estado === 'apartada')->count(),
            'ocupadas' => $estados->where(fn (string $estado) => $estado === 'ocupada')->count(),
            'total' => $estados->count(),
        ];
    }

    /**
     * El próximo servicio del restaurante: hoy, si el local abre y todavía queda algún turno por terminar;
     * si no, el próximo día abierto dentro de la ventana de reservas. `null` si no hay ninguno
     * (el local cerrado todos esos días o sin turnos activos).
     *
     * @return array{fecha: CarbonImmutable, turnos: Collection<int, Turno>}|null
     */
    public function proximoServicio(CarbonImmutable $ahora): ?array
    {
        return $this->proximosServicios($ahora, 1)->first();
    }

    /**
     * Los próximos `$cuantos` días en que el restaurante atiende, cada uno con sus turnos. Hoy solo cuentan los
     * turnos que no terminaron (si ya terminaron todos, hoy no aparece). Se detiene al llegar al límite de la
     * ventana de reservas, así que puede devolver menos días de los pedidos.
     *
     * @return Collection<int, array{fecha: CarbonImmutable, turnos: Collection<int, Turno>}>
     */
    public function proximosServicios(CarbonImmutable $ahora, int $cuantos): Collection
    {
        $turnos = Turno::where('activo', true)->orderBy('hora_inicio')->get();
        $servicios = collect();

        for ($dias = 0; $dias <= ReservationService::DIAS_MAXIMOS_ADELANTE && $servicios->count() < $cuantos; $dias++) {
            $fecha = $ahora->startOfDay()->addDays($dias);

            if (! DiaAtencion::estaAbierto($fecha)) {
                continue;
            }

            // Hoy solo cuentan los turnos que no terminaron; los días siguientes, todos.
            $quedan = $dias === 0
                ? $turnos->filter(fn (Turno $turno) => $turno->hora_fin > $ahora->format('H:i:s'))->values()
                : $turnos;

            if ($quedan->isNotEmpty()) {
                $servicios->push(['fecha' => $fecha, 'turnos' => $quedan]);
            }
        }

        return $servicios;
    }

    /**
     * Las mesas activas, ordenadas por número, cada una con su zona y su reserva activa de ese día
     * y turno (a lo sumo una, por el índice único de la base). Es una sola consulta para todas
     * las mesas (eager loading), no una por mesa.
     *
     * @return Collection<int, Mesa>
     */
    private function mesasDelTurno(CarbonImmutable $date, Turno $turno, bool $conCliente = false): Collection
    {
        return Mesa::query()
            ->where('activa', true)
            ->with([
                'zona',
                'reservas' => fn ($consulta) => $consulta
                    ->where('fecha_reserva', $date->toDateString())
                    ->where('turno_id', $turno->id)
                    ->where('activa', 1)
                    ->with($conCliente ? ['estado', 'user'] : ['estado']),
            ])
            ->orderBy('numero')
            ->get();
    }

    private function estadoDe(?Reserva $reserva): string
    {
        if ($reserva === null) {
            return 'libre';
        }

        // Una reserva activa que no está solo «confirmada» (sentada o completada)
        // sigue bloqueando el turno, así que la mesa se muestra ocupada.
        return $reserva->estado->codigo === 'confirmada' ? 'apartada' : 'ocupada';
    }
}
