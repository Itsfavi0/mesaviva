<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\ListaEsperaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un cliente esperando que se libere una mesa en una fecha y turno llenos.
 * Estados: `esperando` (en la fila), `avisada` (ya se le avisó), `atendida` (reservó ese turno) y `cancelada` (salió de la lista).
 */
#[Table(name: 'lista_espera')]
#[Fillable(['user_id', 'turno_id', 'fecha_reserva', 'personas', 'estado', 'avisada_en', 'activa'])]
class ListaEspera extends Model
{
    /** @use HasFactory<ListaEsperaFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'fecha_reserva' => 'date',
            'personas' => 'integer',
            'avisada_en' => 'datetime',
            // 1 mientras la espera vive (esperando o avisada); null al cerrarse (atendida o cancelada).
            'activa' => 'integer',
        ];
    }

    /** Esperas vivas (`esperando` o `avisada`) de hoy en adelante. */
    public function scopeVigentes(Builder $consulta): Builder
    {
        return $consulta
            ->where('activa', 1)
            ->where('fecha_reserva', '>=', CarbonImmutable::now()->toDateString());
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function turno(): BelongsTo
    {
        return $this->belongsTo(Turno::class, 'turno_id');
    }
}
