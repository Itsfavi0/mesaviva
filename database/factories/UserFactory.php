<?php

namespace Database\Factories;

use App\Models\Rol;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'rol_id' => fn () => Rol::firstOrCreate(
                ['codigo' => 'cliente'],
                ['etiqueta' => 'Cliente'],
            )->id,
        ];
    }

    public function cliente(): static
    {
        return $this->conRol('cliente');
    }

    public function personal(): static
    {
        return $this->conRol('personal');
    }

    public function administrador(): static
    {
        return $this->conRol('administrador');
    }

    /**
     * Asigna el rol con ese código (lo crea si todavía no existe en la base).
     */
    public function conRol(string $codigo): static
    {
        return $this->state(fn (array $attributes) => [
            'rol_id' => Rol::firstOrCreate(
                ['codigo' => $codigo],
                ['etiqueta' => ucfirst($codigo)],
            )->id,
        ]);
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
