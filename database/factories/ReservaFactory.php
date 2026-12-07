<?php

namespace Database\Factories;

use App\Models\EstadoReserva;
use App\Models\Mesa;
use App\Models\Reserva;
use App\Models\Turno;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Reserva>
 */
class ReservaFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'mesa_id' => Mesa::factory(),
            'turno_id' => Turno::factory(),
            'fecha_reserva' => fake()->dateTimeBetween('+1 day', '+20 days')->format('Y-m-d'),
            'personas' => 2,
            'estado_id' => self::estadoId('confirmada', 'Confirmada'),
            'notas' => null,
            'hora_llegada' => null,
            'activa' => 1,
        ];
    }

    /** Sentada: a alguien lo sentaron hoy, así que la fecha es la de hoy (se puede cambiar al crearla). */
    public function sentada(): static
    {
        return $this->state(fn () => [
            'estado_id' => self::estadoId('sentada', 'Sentada'),
            'fecha_reserva' => now()->toDateString(),
            'hora_llegada' => now(),
        ]);
    }

    public function completada(): static
    {
        return $this->state(fn () => [
            'estado_id' => self::estadoId('completada', 'Completada'),
            'hora_llegada' => now()->subHour(),
        ]);
    }

    /** Cancelada: pierde la marca de activa y libera el turno. */
    public function cancelada(): static
    {
        return $this->state(fn () => [
            'estado_id' => self::estadoId('cancelada', 'Cancelada'),
            'activa' => null,
        ]);
    }

    /** No presentado: también libera el turno. */
    public function noPresentado(): static
    {
        return $this->state(fn () => [
            'estado_id' => self::estadoId('no_presentado', 'No se presentó'),
            'activa' => null,
        ]);
    }

    private static function estadoId(string $codigo, string $etiqueta): int
    {
        return EstadoReserva::firstOrCreate(['codigo' => $codigo], ['etiqueta' => $etiqueta])->id;
    }
}
