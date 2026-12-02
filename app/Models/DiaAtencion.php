<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Un día de la semana en que el local abre o cierra.
 * dia_semana: 0 = domingo ... 6 = sábado (igual que Carbon::dayOfWeek).
 */
#[Table(name: 'dias_atencion', timestamps: false)]
#[Fillable(['dia_semana', 'abierto'])]
class DiaAtencion extends Model
{
    /** Nombres de los días en el orden de `dia_semana` (0 = domingo). */
    public const NOMBRES = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];

    /**
     * ¿El restaurante atiende ese día de la semana? Un día que no está configurado cuenta como cerrado.
     * Lo usan la reserva (ReservationService) y la consulta de disponibilidad del mapa.
     */
    public static function estaAbierto(CarbonInterface $fecha): bool
    {
        return (bool) self::where('dia_semana', $fecha->dayOfWeek)->value('abierto');
    }

    public function nombre(): string
    {
        return self::NOMBRES[$this->dia_semana];
    }

    protected function casts(): array
    {
        return [
            'dia_semana' => 'integer',
            'abierto' => 'boolean',
        ];
    }
}
