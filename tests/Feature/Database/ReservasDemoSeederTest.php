<?php

use App\Models\Mesa;
use App\Models\Reserva;
use App\Models\Turno;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Database\Seeders\ReservasDemoSeeder;

// Reservas de relleno para que el mapa y el reporte de la demostración no se vean vacíos.
beforeEach(function () {
    $this->seed(DemoSeeder::class);
    $this->relleno = fn () => Reserva::where('notas', 'DEMO-RESERVAS');
});

it('fills today, the coming days and the past days', function () {
    $hoy = CarbonImmutable::today()->toDateString();

    expect(($this->relleno)()->count())->toBeGreaterThan(60)
        ->and(($this->relleno)()->where('fecha_reserva', '>=', $hoy)->count())->toBeGreaterThan(30)
        ->and(($this->relleno)()->where('fecha_reserva', '<', $hoy)->count())->toBeGreaterThan(30);
});

it('gives the past a mix of visits, no-shows and cancellations for the attendance report', function () {
    $estados = ($this->relleno)()->where('fecha_reserva', '<', CarbonImmutable::today()->toDateString())->with('estado')->get()->countBy(fn (Reserva $r) => $r->estado->codigo);

    expect($estados['completada'])->toBeGreaterThan($estados['no_presentado'])
        ->and($estados['no_presentado'])->toBeGreaterThan(0)
        ->and($estados['cancelada'])->toBeGreaterThan(0);
});

it('gives today tables to seat, a finished visit and others still to come', function () {
    $hoy = ($this->relleno)()->where('fecha_reserva', CarbonImmutable::today()->toDateString())->with('estado')->get()->countBy(fn (Reserva $r) => $r->estado->codigo);

    // Hoy puede ser un día cerrado (entonces no hay nada); si está abierto, hay de todo.
    expect($hoy->get('sentada', 2))->toBe(2)
        ->and($hoy->get('completada', 1))->toBe(1)
        ->and($hoy->get('confirmada', 1))->toBeGreaterThan(0);
});

it('never gives a client more pending reservations than the site allows', function () {
    $maximo = config('mesaviva.max_reservas_activas');

    User::where('email', 'like', 'cliente%@mesaviva.test')->get()->each(function (User $cliente) use ($maximo) {
        $pendientes = Reserva::where('user_id', $cliente->id)->pendientes()->count();
        expect($pendientes)->toBeLessThanOrEqual($maximo);
    });
});

it('never uses a table twice in the same day and shift', function () {
    $repetidas = Reserva::where('activa', 1)->selectRaw('mesa_id, fecha_reserva, turno_id, count(*) as n')->groupBy('mesa_id', 'fecha_reserva', 'turno_id')->havingRaw('count(*) > 1')->get();

    expect($repetidas)->toBeEmpty();
});

it('keeps the full shift of the waitlist demo full', function () {
    $llena = Reserva::where('notas', 'DEMO-ESPERA')->first();
    $mesasActivas = Mesa::where('activa', true)->count();

    $ocupadas = Reserva::where('fecha_reserva', $llena->fecha_reserva->toDateString())->where('turno_id', $llena->turno_id)->where('activa', 1)->count();

    expect($ocupadas)->toBe($mesasActivas);
});

it('puts reservations in more than one shift and in both floors', function () {
    $conTurno = ($this->relleno)()->pluck('turno_id')->unique()->count();
    $pisos = ($this->relleno)()->with('mesa')->get()->pluck('mesa.piso')->unique()->sort()->values()->all();

    expect($conTurno)->toBe(Turno::where('activo', true)->count())->and($pisos)->toBe([1, 2]);
});

it('can be run twice with the same result', function () {
    $antes = ($this->relleno)()->count();

    $this->seed(ReservasDemoSeeder::class);

    expect(($this->relleno)()->count())->toBe($antes)
        ->and(User::where('email', 'like', 'cliente%@mesaviva.test')->count())->toBe(30);
});
