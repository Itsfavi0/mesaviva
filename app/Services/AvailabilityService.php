<?php

namespace App\Services;

use App\Models\Mesa;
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
     * @return Collection<int, array{id: int, numero: int, zona: string, piso: int, capacidad: int, pos_x: float, pos_z: float, estado: string}>
     */
    public function forSlot(CarbonImmutable $date, Turno $turno, int $personas): Collection
    {
        // Una sola consulta trae cada mesa con su zona y su reserva activa de ese día y turno
        // (a lo sumo una, por el índice único de la base).
        $mesas = Mesa::query()
            ->where('activa', true)
            ->with([
                'zona',
                'reservas' => fn ($consulta) => $consulta
                    ->where('fecha_reserva', $date->toDateString())
                    ->where('turno_id', $turno->id)
                    ->where('activa', 1)
                    ->with('estado'),
            ])
            ->orderBy('numero')
            ->get();

        return $mesas->map(fn (Mesa $mesa) => [
            'id' => $mesa->id,
            'numero' => $mesa->numero,
            'zona' => $mesa->zona->nombre,
            'piso' => $mesa->piso,
            'capacidad' => $mesa->capacidad,
            'pos_x' => $mesa->pos_x,
            'pos_z' => $mesa->pos_z,
            'estado' => $this->estadoDe($mesa, $personas),
        ])->values();
    }

    private function estadoDe(Mesa $mesa, int $personas): string
    {
        // Si el grupo no encaja en la mesa (es más grande que su capacidad o más chico que su
        // mínimo), ese estado manda sobre cualquier reserva.
        if (! $mesa->admite($personas)) {
            return 'no_cabe';
        }

        $reserva = $mesa->reservas->first();

        if ($reserva === null) {
            return 'libre';
        }

        // Una reserva activa que no está solo «confirmada» (sentada o completada)
        // sigue bloqueando el turno, así que la mesa se muestra ocupada.
        return $reserva->estado->codigo === 'confirmada' ? 'apartada' : 'ocupada';
    }
}
