<?php

namespace App\Models;

use Database\Factories\MesaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Table(name: 'mesas')]
#[Fillable(['zona_id', 'numero', 'piso', 'capacidad', 'pos_x', 'pos_z', 'forma', 'activa'])]
class Mesa extends Model
{
    /** @use HasFactory<MesaFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'numero' => 'integer',
            'piso' => 'integer',
            'capacidad' => 'integer',
            'pos_x' => 'float',
            'pos_z' => 'float',
            'activa' => 'boolean',
        ];
    }

    public function zona(): BelongsTo
    {
        return $this->belongsTo(Zona::class, 'zona_id');
    }

    public function reservas(): HasMany
    {
        return $this->hasMany(Reserva::class, 'mesa_id');
    }
}
