<?php

use App\Models\ListaEspera;
use App\Models\Mesa;
use App\Models\Reserva;
use App\Models\Turno;
use App\Models\User;
use App\Services\ReservationService;
use App\Services\WaitlistService;
use Carbon\CarbonImmutable;

// «Hoy» de todas las pruebas: domingo 10 de enero de 2027, 12:00 (hora de Lima). Mañana, a las 19:00, el turno está lleno:
// Ana tiene la mesa de 4 (para 4 personas) y otro cliente la de 2.
beforeEach(function () {
    $this->seed();

    $this->travelTo(CarbonImmutable::parse('2027-01-10 12:00', 'America/Lima'));
    config(['mesaviva.max_reservas_activas' => 20]); // el tope por cliente tiene sus propias pruebas (HardeningTest)

    $this->reservas = app(ReservationService::class);
    $this->lista = app(WaitlistService::class);
    $this->turno = Turno::factory()->create(['hora_inicio' => '19:00:00', 'hora_fin' => '20:30:00']);
    $this->mesa4 = Mesa::factory()->create(['capacidad' => 4]); // admite 3 o 4
    $this->mesa2 = Mesa::factory()->create(['capacidad' => 2]); // admite 1 o 2
    $this->manana = CarbonImmutable::parse('2027-01-11', 'America/Lima');

    $this->ana = User::factory()->cliente()->create();
    $this->luis = User::factory()->cliente()->create();
    $this->mara = User::factory()->cliente()->create();

    $this->reservaAna = $this->reservas->book($this->ana, $this->mesa4, $this->turno, $this->manana, 4);
    $this->reservas->book(User::factory()->cliente()->create(), $this->mesa2, $this->turno, $this->manana, 2);
});

it('notifies the first waiting client whose party fits the freed table', function () {
    $luis = $this->lista->join($this->luis, $this->turno, $this->manana, 4);
    $mara = $this->lista->join($this->mara, $this->turno, $this->manana, 4);

    $this->reservas->cancel($this->reservaAna, $this->ana);

    expect($luis->fresh()->estado)->toBe('avisada')
        ->and($luis->fresh()->avisada_en)->not->toBeNull()
        ->and($luis->fresh()->activa)->toBe(1)
        ->and($mara->fresh()->estado)->toBe('esperando')
        ->and(ListaEspera::count())->toBe(2); // quien canceló no entra solo en la lista
});

it('skips a waiting client whose party does not fit the freed table', function () {
    // Un grupo de 2 también puede esperar (la mesa de 2 está ocupada), pero la mesa de 4 liberada no lo admite.
    $de2 = $this->lista->join($this->luis, $this->turno, $this->manana, 2);
    $de4 = $this->lista->join($this->mara, $this->turno, $this->manana, 4);

    $this->reservas->cancel($this->reservaAna, $this->ana);

    expect($de2->fresh()->estado)->toBe('esperando')
        ->and($de4->fresh()->estado)->toBe('avisada');
});

it('skips a waiting client who already has a reservation in that shift', function () {
    $luis = $this->lista->join($this->luis, $this->turno, $this->manana, 4);
    $mara = $this->lista->join($this->mara, $this->turno, $this->manana, 4);
    Reserva::factory()->create([
        'user_id' => $this->luis->id,
        'mesa_id' => Mesa::factory()->create(['capacidad' => 4])->id,
        'turno_id' => $this->turno->id,
        'fecha_reserva' => '2027-01-11',
        'personas' => 4,
    ]);

    $this->reservas->cancel($this->reservaAna, $this->ana);

    expect($luis->fresh()->estado)->toBe('esperando')
        ->and($mara->fresh()->estado)->toBe('avisada');
});

it('does not notify for another date or another shift', function () {
    $otroTurno = Turno::factory()->create(['hora_inicio' => '21:00:00', 'hora_fin' => '22:30:00']);
    $otraFecha = ListaEspera::factory()->create(['user_id' => $this->luis->id, 'turno_id' => $this->turno->id, 'fecha_reserva' => '2027-01-12', 'personas' => 4]);
    $otroTur = ListaEspera::factory()->create(['user_id' => $this->mara->id, 'turno_id' => $otroTurno->id, 'fecha_reserva' => '2027-01-11', 'personas' => 4]);

    $this->reservas->cancel($this->reservaAna, $this->ana);

    expect($otraFecha->fresh()->estado)->toBe('esperando')
        ->and($otroTur->fresh()->estado)->toBe('esperando');
});

it('does not notify when the shift already started', function () {
    $hoy = Reserva::factory()->create([
        'user_id' => User::factory()->cliente()->create()->id,
        'mesa_id' => $this->mesa4->id,
        'turno_id' => $this->turno->id,
        'fecha_reserva' => '2027-01-10',
        'personas' => 4,
    ]);
    $luis = ListaEspera::factory()->create(['user_id' => $this->luis->id, 'turno_id' => $this->turno->id, 'fecha_reserva' => '2027-01-10', 'personas' => 4]);

    $this->travelTo(CarbonImmutable::parse('2027-01-10 19:30', 'America/Lima'));
    $admin = User::factory()->administrador()->create();

    $cancelada = $this->reservas->cancel($hoy, $admin);

    expect($cancelada->estado->codigo)->toBe('cancelada')
        ->and($this->lista->notifyOnCancellation($cancelada))->toBeNull()
        ->and($luis->fresh()->estado)->toBe('esperando');
});

it('notifies when an administrator cancels', function () {
    $luis = $this->lista->join($this->luis, $this->turno, $this->manana, 4);
    $admin = User::factory()->administrador()->create();

    $this->reservas->cancel($this->reservaAna, $admin);

    expect($luis->fresh()->estado)->toBe('avisada');
});

it('notifies a different client on each cancellation', function () {
    $otraMesa4 = Mesa::factory()->create(['capacidad' => 4]);
    $beto = User::factory()->cliente()->create();
    $reservaBeto = $this->reservas->book($beto, $otraMesa4, $this->turno, $this->manana, 4);
    $nico = User::factory()->cliente()->create();

    $luis = $this->lista->join($this->luis, $this->turno, $this->manana, 4);
    $mara = $this->lista->join($this->mara, $this->turno, $this->manana, 4);
    $esperaNico = $this->lista->join($nico, $this->turno, $this->manana, 4);

    $this->reservas->cancel($this->reservaAna, $this->ana);
    $this->reservas->cancel($reservaBeto, $beto);

    expect($luis->fresh()->estado)->toBe('avisada')
        ->and($mara->fresh()->estado)->toBe('avisada')
        ->and($esperaNico->fresh()->estado)->toBe('esperando');
});

it('closes the entry as atendida when the client books the shift', function () {
    $luis = $this->lista->join($this->luis, $this->turno, $this->manana, 4);
    $this->reservas->cancel($this->reservaAna, $this->ana);
    expect($luis->fresh()->estado)->toBe('avisada');

    $this->reservas->book($this->luis, $this->mesa4, $this->turno, $this->manana, 4);

    expect($luis->fresh()->estado)->toBe('atendida')->and($luis->fresh()->activa)->toBeNull();
});

it('keeps the cancellation when notifying fails', function () {
    $this->mock(WaitlistService::class, fn ($mock) => $mock->shouldReceive('notifyOnCancellation')->once()->andThrow(new RuntimeException('boom')));

    $cancelada = $this->reservas->cancel($this->reservaAna, $this->ana);

    expect($cancelada->estado->codigo)->toBe('cancelada')->and($cancelada->activa)->toBeNull();
});

it('skips a waiting client who has reached the pending-reservations limit', function () {
    // Con el tope real, quien ya tiene su máximo de reservas pendientes no podría reservar la mesa: el aviso pasa al siguiente.
    config(['mesaviva.max_reservas_activas' => 1]);
    $luis = $this->lista->join($this->luis, $this->turno, $this->manana, 4);
    $mara = $this->lista->join($this->mara, $this->turno, $this->manana, 4);
    Reserva::factory()->create([
        'user_id' => $this->luis->id,
        'mesa_id' => Mesa::factory()->create(['capacidad' => 4])->id,
        'turno_id' => Turno::factory()->create(['hora_inicio' => '12:00:00', 'hora_fin' => '13:30:00'])->id,
        'fecha_reserva' => '2027-01-12',
        'personas' => 4,
    ]);

    $this->reservas->cancel($this->reservaAna, $this->ana);

    expect($luis->fresh()->estado)->toBe('esperando')
        ->and($mara->fresh()->estado)->toBe('avisada');
});
