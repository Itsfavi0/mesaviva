<?php

namespace App\Models;

use Database\Factories\ZonaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Table(name: 'zonas', timestamps: false)]
#[Fillable(['nombre'])]
class Zona extends Model
{
    /** @use HasFactory<ZonaFactory> */
    use HasFactory;

    public function mesas(): HasMany
    {
        return $this->hasMany(Mesa::class, 'zona_id');
    }
}
