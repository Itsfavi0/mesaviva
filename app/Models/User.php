<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

// rol_id NO está en Fillable a propósito: el rol solo se asigna desde el código del servidor.
#[Fillable(['name', 'email', 'telefono', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /** ¿El usuario tiene alguno de estos roles? Ejemplo: `$user->tieneRol('personal', 'administrador')`. */
    public function tieneRol(string ...$codigos): bool
    {
        return in_array($this->rol?->codigo, $codigos, true);
    }

    public function esAdministrador(): bool
    {
        return $this->tieneRol('administrador');
    }

    public function rol(): BelongsTo
    {
        return $this->belongsTo(Rol::class, 'rol_id');
    }

    public function reservas(): HasMany
    {
        return $this->hasMany(Reserva::class, 'user_id');
    }

    public function esperas(): HasMany
    {
        return $this->hasMany(ListaEspera::class, 'user_id');
    }
}
