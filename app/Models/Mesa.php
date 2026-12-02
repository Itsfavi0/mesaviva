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

    /**
     * Grupo más chico que admite la mesa: su capacidad menos 1 (y nunca menos de 1).
     * Mesa de 2: desde 1. Mesa de 4: desde 3. Mesa de 6: desde 5. Mesa de 8: desde 7.
     * Así una pareja no ocupa la mesa del chef ni el salón privado (decisión de Favio, 2026-12-02).
     */
    public function capacidadMinima(): int
    {
        return max(1, $this->capacidad - 1);
    }

    /** El rango de la mesa dicho en palabras: «de 3 a 4 personas» (o «1 persona» si el mínimo y el máximo coinciden). */
    public function rangoDePersonas(): string
    {
        $minimo = $this->capacidadMinima();

        return $minimo === $this->capacidad
            ? "{$this->capacidad} persona"
            : "de {$minimo} a {$this->capacidad} personas";
    }

    /** ¿Un grupo de este tamaño puede sentarse en la mesa? */
    public function admite(int $personas): bool
    {
        return $personas >= $this->capacidadMinima() && $personas <= $this->capacidad;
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
