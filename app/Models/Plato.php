<?php

namespace App\Models;

use Database\Factories\PlatoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Table(name: 'platos')]
#[Fillable(['categoria_id', 'nombre', 'descripcion', 'precio', 'ruta_imagen', 'disponible'])]
class Plato extends Model
{
    /** @use HasFactory<PlatoFactory> */
    use HasFactory, SoftDeletes;

    protected function casts(): array
    {
        return [
            'precio' => 'decimal:2',
            'disponible' => 'boolean',
        ];
    }

    public function categoria(): BelongsTo
    {
        return $this->belongsTo(Categoria::class, 'categoria_id');
    }

    public function alergenos(): BelongsToMany
    {
        return $this->belongsToMany(Alergeno::class, 'plato_alergeno', 'plato_id', 'alergeno_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ItemPedido::class, 'plato_id');
    }
}
