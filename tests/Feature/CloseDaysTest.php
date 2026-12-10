<?php

use App\Models\Reserva;
use App\Services\ReservationService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;

// Cierre de los días que ya pasaron: si el personal olvidó pulsar «Terminó» o «No se presentó», al terminar el día
// las reservas no se quedan para siempre «sentadas» o «confirmadas» (ensucian el reporte de asistencia).
// «Hoy» de estas pruebas: domingo 10 de enero de 2027, 12:00 (hora de Lima).
beforeEach(function () {
    $this->seed();
    config(['mesaviva.pedidos' => false]);
    $this->travelTo(CarbonImmutable::parse('2027-01-10 12:00', 'America/Lima'));

    $this->reserva = fn (?string $estado, string $fecha) => ($estado === null ? Reserva::factory() : Reserva::factory()->{$estado}())->create(['fecha_reserva' => $fecha]);
    $this->estadoDe = fn (Reserva $reserva) => $reserva->fresh()->estado->codigo;
    $this->cerrar = fn () => app(ReservationService::class)->closePastDays();
});

it('completes a seated reservation of a day that already passed', function () {
    $reserva = ($this->reserva)('sentada', '2027-01-09');

    $cerradas = ($this->cerrar)();

    expect(($this->estadoDe)($reserva))->toBe('completada')
        ->and($cerradas['completadas'])->toBe(1);
});

it('marks as no-show a confirmed reservation of a day that already passed and frees its slot', function () {
    $reserva = ($this->reserva)(null, '2027-01-09');

    $cerradas = ($this->cerrar)();

    expect(($this->estadoDe)($reserva))->toBe('no_presentado')
        ->and($reserva->fresh()->activa)->toBeNull()
        ->and($cerradas['no_presentadas'])->toBe(1);
});

it('does not touch today or the future', function (string $fecha) {
    $sentada = ($this->reserva)('sentada', $fecha);
    $confirmada = ($this->reserva)(null, $fecha);

    ($this->cerrar)();

    expect(($this->estadoDe)($sentada))->toBe('sentada')
        ->and(($this->estadoDe)($confirmada))->toBe('confirmada');
})->with(['hoy' => '2027-01-10', 'mañana' => '2027-01-11', 'dentro de un mes' => '2027-02-05']);

it('leaves the other states of past days as they are', function (string $estado) {
    $reserva = ($this->reserva)($estado, '2027-01-05');

    ($this->cerrar)();

    expect(($this->estadoDe)($reserva))->toBe(['cancelada' => 'cancelada', 'noPresentado' => 'no_presentado', 'completada' => 'completada'][$estado]);
})->with(['cancelada', 'noPresentado', 'completada']);

it('does not complete seated tables of past days when orders are on, because they still have a bill to charge', function () {
    config(['mesaviva.pedidos' => true]);
    $sentada = ($this->reserva)('sentada', '2027-01-09');
    $confirmada = ($this->reserva)(null, '2027-01-09');

    $cerradas = ($this->cerrar)();

    expect(($this->estadoDe)($sentada))->toBe('sentada')
        ->and(($this->estadoDe)($confirmada))->toBe('no_presentado')
        ->and($cerradas)->toBe(['completadas' => 0, 'no_presentadas' => 1]);
});

it('can run again without changing anything', function () {
    ($this->reserva)('sentada', '2027-01-09');
    ($this->reserva)(null, '2027-01-08');

    ($this->cerrar)();
    $segunda = ($this->cerrar)();

    expect($segunda)->toBe(['completadas' => 0, 'no_presentadas' => 0]);
});

it('uses the Lima day: at 23:30 the day is not over yet', function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-10 23:30', 'America/Lima'));
    $deHoy = ($this->reserva)(null, '2027-01-10');
    $deAyer = ($this->reserva)(null, '2027-01-09');

    ($this->cerrar)();

    expect(($this->estadoDe)($deHoy))->toBe('confirmada')
        ->and(($this->estadoDe)($deAyer))->toBe('no_presentado');
});

it('leaves the attendance report without reservations still «por llegar» on past days', function () {
    ($this->reserva)(null, '2027-01-09');
    ($this->reserva)('sentada', '2027-01-09');

    ($this->cerrar)();

    $asistencia = app(App\Services\SalesReport::class)->attendance(CarbonImmutable::parse('2027-01-09'), CarbonImmutable::parse('2027-01-09'));
    expect($asistencia['por_llegar'])->toBe(0)
        ->and($asistencia['llegaron'])->toBe(1)
        ->and($asistencia['no_presentado'])->toBe(1);
});

it('has an artisan command that reports what it closed', function () {
    ($this->reserva)('sentada', '2027-01-09');
    ($this->reserva)(null, '2027-01-09');

    $this->artisan('reservas:cerrar-dias-pasados')
        ->expectsOutputToContain('1 visita terminada')
        ->expectsOutputToContain('1 no presentada')
        ->assertExitCode(0);
});

it('is scheduled to run every day after midnight', function () {
    $evento = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains($e->command ?? '', 'reservas:cerrar-dias-pasados'));

    expect($evento)->not->toBeNull()
        ->and($evento->expression)->toBe('0 4 * * *')
        ->and($evento->withoutOverlapping)->toBeTrue();
});
