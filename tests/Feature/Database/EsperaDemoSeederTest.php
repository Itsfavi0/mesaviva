<?php

use App\Models\DiaAtencion;
use App\Models\ListaEspera;
use App\Models\Mesa;
use App\Models\Reserva;
use App\Models\Turno;
use App\Models\User;
use App\Services\AvailabilityService;
use App\Services\ReservationService;
use App\Services\WaitlistService;
use Carbon\CarbonImmutable;
use Database\Seeders\EsperaDemoSeeder;

// El turno lleno de la demostración de la lista de espera. «Hoy» de estas pruebas: domingo 10 de enero de 2027, 12:00 (hora de Lima).
beforeEach(function () {
    $this->seed();
    $this->travelTo(CarbonImmutable::parse('2027-01-10 12:00', 'America/Lima'));

    foreach ([2, 4, 4, 6, 8, 2] as $i => $capacidad) {
        Mesa::factory()->create(['numero' => $i + 1, 'capacidad' => $capacidad]);
    }

    DiaAtencion::query()->update(['abierto' => true]);

    $this->turno = Turno::where('activo', true)->orderBy('hora_inicio')->first();
    $this->sembrar = fn () => $this->seed(EsperaDemoSeeder::class);
});

it('fills every active table for the first open day from tomorrow', function () {
    ($this->sembrar)();

    $reservas = Reserva::where('fecha_reserva', '2027-01-11')->where('turno_id', $this->turno->id)->where('activa', 1)->get();

    expect($reservas)->toHaveCount(Mesa::where('activa', true)->count())
        ->and($reservas->pluck('mesa_id')->unique())->toHaveCount($reservas->count());

    // Cada una pide la capacidad completa de su mesa, y el turno queda lleno para un grupo de 4.
    foreach ($reservas as $reserva) {
        expect($reserva->personas)->toBe($reserva->mesa->capacidad)->and($reserva->notas)->toBe('DEMO-ESPERA');
    }

    $estados = app(AvailabilityService::class)->forSlot(CarbonImmutable::parse('2027-01-11', 'America/Lima'), $this->turno, 4)->pluck('estado');

    expect($estados)->not->toContain('libre');
});

it('gives lleno01 a table of 4', function () {
    ($this->sembrar)();

    $lleno01 = User::where('email', 'lleno01@mesaviva.test')->firstOrFail();

    expect($lleno01->tieneRol('cliente'))->toBeTrue()
        ->and($lleno01->reservas()->where('activa', 1)->first()->mesa->capacidad)->toBe(4);
});

it('skips a closed day', function () {
    DiaAtencion::where('dia_semana', 1)->update(['abierto' => false]); // el lunes 11

    ($this->sembrar)();

    expect(Reserva::where('notas', 'DEMO-ESPERA')->pluck('fecha_reserva')->map->toDateString()->unique()->all())->toBe(['2027-01-12']);
});

it('can be run again without duplicating anything', function () {
    ($this->sembrar)();
    $usuarios = User::count();
    $reservas = Reserva::count();

    ($this->sembrar)();

    expect(User::count())->toBe($usuarios)->and(Reserva::count())->toBe($reservas)->and(ListaEspera::count())->toBe(0);
});

it('leaves a table that someone else already holds alone', function () {
    $ocupada = Mesa::where('numero', 2)->firstOrFail();
    $ajena = Reserva::factory()->create(['mesa_id' => $ocupada->id, 'turno_id' => $this->turno->id, 'fecha_reserva' => '2027-01-11', 'personas' => 4]);

    ($this->sembrar)();

    expect(Reserva::where('mesa_id', $ocupada->id)->where('fecha_reserva', '2027-01-11')->where('turno_id', $this->turno->id)->where('activa', 1)->pluck('id')->all())->toBe([$ajena->id])
        ->and(Reserva::where('notas', 'DEMO-ESPERA')->count())->toBe(Mesa::count() - 1);
});

it('refuses to run in production', function () {
    app()->detectEnvironment(fn () => 'production');

    (new EsperaDemoSeeder)->run();

    expect(User::where('email', 'like', 'lleno%')->count())->toBe(0)->and(Reserva::count())->toBe(0);
});

it('lets luis join the waitlist and be notified when lleno01 cancels', function () {
    ($this->sembrar)();
    $luis = User::factory()->cliente()->create(['email' => 'luis@mesaviva.test']);
    $manana = CarbonImmutable::parse('2027-01-11', 'America/Lima');

    $espera = app(WaitlistService::class)->join($luis, $this->turno, $manana, 4);

    $lleno01 = User::where('email', 'lleno01@mesaviva.test')->firstOrFail();
    app(ReservationService::class)->cancel($lleno01->reservas()->where('activa', 1)->firstOrFail(), $lleno01);

    expect($espera->fresh()->estado)->toBe('avisada');
});
