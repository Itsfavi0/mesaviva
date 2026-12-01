<?php

namespace App\Models;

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
    protected function casts(): array
    {
        return [
            'dia_semana' => 'integer',
            'abierto' => 'boolean',
        ];
    }
}
