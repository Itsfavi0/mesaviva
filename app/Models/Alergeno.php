<?php

namespace App\Models;

use Database\Factories\AlergenoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Table(name: 'alergenos', timestamps: false)]
#[Fillable(['nombre'])]
class Alergeno extends Model
{
    /** @use HasFactory<AlergenoFactory> */
    use HasFactory;

    public function platos(): BelongsToMany
    {
        return $this->belongsToMany(Plato::class, 'plato_alergeno', 'alergeno_id', 'plato_id');
    }
}
