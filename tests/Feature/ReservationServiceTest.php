<?php

use App\Exceptions\Reservation\CancellationTooLate;
use App\Exceptions\Reservation\InvalidPartySize;
use App\Exceptions\Reservation\OutsideBookingWindow;
use App\Exceptions\Reservation\RestaurantClosed;
use App\Exceptions\Reservation\TableAlreadyBooked;
use App\Exceptions\Reservation\UserAlreadyBooked;
use App\Models\DiaAtencion;
use App\Models\Mesa;
use App\Models\Reserva;
use App\Models\Turno;
use App\Models\User;
use App\Services\ReservationService;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;

// «Hoy» de todas las pruebas: domingo 10 de enero de 2027, 12:00 (hora de Lima).
// El turno es propio de la prueba, con horas fijas (19:00 a 20:30): no depende de los turnos que siembre
// TurnoSeeder, así las pruebas siguen valiendo cuando Renzo entregue los turnos definitivos (R1).
beforeEach(function () {
    $this->seed();

    $this->travelTo(CarbonImmutable::parse('2027-01-10 12:00', 'America/Lima'));
    config(['mesaviva.max_reservas_activas' => 20]); // el tope por cliente tiene sus propias pruebas (HardeningTest)

    $this->service = new ReservationService;
    $this->turno = Turno::factory()->create(['hora_inicio' => '19:00:00', 'hora_fin' => '20:30:00']);
    $this->mesa = Mesa::factory()->create(['capacidad' => 2]);
    $this->cliente = User::factory()->cliente()->create();
    $this->manana = CarbonImmutable::parse('2027-01-11', 'America/Lima');
});

it('books a free table', function () {
    $reserva = $this->service->book($this->cliente, $this->mesa, $this->turno, $this->manana, 2);

    expect($reserva->exists)->toBeTrue()
        ->and($reserva->estado->codigo)->toBe('confirmada')
        ->and($reserva->activa)->toBe(1)
        ->and($reserva->personas)->toBe(2)
        ->and($reserva->user_id)->toBe($this->cliente->id)
        ->and($reserva->fecha_reserva->toDateString())->toBe('2027-01-11');
});

it('throws TableAlreadyBooked on the second booking of the same slot', function () {
    $this->service->book($this->cliente, $this->mesa, $this->turno, $this->manana, 2);
    $otro = User::factory()->cliente()->create();

    expect(fn () => $this->service->book($otro, $this->mesa, $this->turno, $this->manana, 2))
        ->toThrow(TableAlreadyBooked::class, 'ya está reservada');

    expect(Reserva::count())->toBe(1);
});

it('frees the slot after cancel', function () {
    $reserva = $this->service->book($this->cliente, $this->mesa, $this->turno, $this->manana, 2);

    $cancelada = $this->service->cancel($reserva, $this->cliente);

    expect($cancelada->estado->codigo)->toBe('cancelada')
        ->and($cancelada->activa)->toBeNull();

    $otro = User::factory()->cliente()->create();
    $nueva = $this->service->book($otro, $this->mesa, $this->turno, $this->manana, 2);

    expect($nueva->exists)->toBeTrue();
});

it('cancels at least 2 hours before the shift, otherwise throws CancellationTooLate', function () {
    $hoy = CarbonImmutable::parse('2027-01-10', 'America/Lima');
    $inicio = CarbonImmutable::parse('2027-01-10 '.$this->turno->hora_inicio, 'America/Lima');

    $reserva = $this->service->book($this->cliente, $this->mesa, $this->turno, $hoy, 2);

    $this->travelTo($inicio->subHours(2)->subMinute());
    $dentroDelMargen = $this->service->cancel($reserva, $this->cliente);
    expect($dentroDelMargen->estado->codigo)->toBe('cancelada');

    $otraMesa = Mesa::factory()->create(['capacidad' => 2]);
    $this->travelTo(CarbonImmutable::parse('2027-01-10 12:00', 'America/Lima'));
    $segunda = $this->service->book($this->cliente, $otraMesa, $this->turno, $hoy, 2);

    $this->travelTo($inicio->subHours(2)->addMinute());
    expect(fn () => $this->service->cancel($segunda, $this->cliente))
        ->toThrow(CancellationTooLate::class);
    expect($segunda->fresh()->activa)->toBe(1);
});

it('seat sets hora_llegada and status sentada', function () {
    $reserva = $this->service->book($this->cliente, $this->mesa, $this->turno, $this->manana, 2);

    $this->travelTo(CarbonImmutable::parse('2027-01-11 19:05', 'America/Lima')); // solo se sienta una reserva de hoy: llegó el día
    $sentada = $this->service->seat($reserva);

    expect($sentada->estado->codigo)->toBe('sentada')
        ->and($sentada->hora_llegada)->not->toBeNull()
        ->and($sentada->hora_llegada->equalTo(now()))->toBeTrue()
        ->and($sentada->activa)->toBe(1);
});

it('rejects a shift that already started today or a past date', function () {
    $hoy = CarbonImmutable::parse('2027-01-10', 'America/Lima');
    $ayer = CarbonImmutable::parse('2027-01-09', 'America/Lima');
    $inicio = CarbonImmutable::parse('2027-01-10 '.$this->turno->hora_inicio, 'America/Lima');

    $this->travelTo($inicio->addMinute());
    expect(fn () => $this->service->book($this->cliente, $this->mesa, $this->turno, $hoy, 2))
        ->toThrow(OutsideBookingWindow::class);

    expect(fn () => $this->service->book($this->cliente, $this->mesa, $this->turno, $ayer, 2))
        ->toThrow(OutsideBookingWindow::class);

    expect(Reserva::count())->toBe(0);
});

it('rejects a date more than 30 days ahead but accepts day 30', function () {
    $dia30 = CarbonImmutable::parse('2027-02-09', 'America/Lima');
    $dia31 = CarbonImmutable::parse('2027-02-10', 'America/Lima');

    expect($this->service->book($this->cliente, $this->mesa, $this->turno, $dia30, 2)->exists)->toBeTrue();

    expect(fn () => $this->service->book($this->cliente, $this->mesa, $this->turno, $dia31, 2))
        ->toThrow(OutsideBookingWindow::class);
});

it('rejects a closed business day', function () {
    DiaAtencion::where('dia_semana', $this->manana->dayOfWeek)->update(['abierto' => false]);

    expect(fn () => $this->service->book($this->cliente, $this->mesa, $this->turno, $this->manana, 2))
        ->toThrow(RestaurantClosed::class);

    expect(Reserva::count())->toBe(0);
});

it('rejects a party size outside the table range, from capacity minus 1 up to capacity', function () {
    $mesaDe4 = Mesa::factory()->create(['capacidad' => 4]);

    // La mesa de 4 admite 3 o 4: 0, 2 y 5 se rechazan (mínimo, grupo muy chico, y más que la capacidad).
    foreach ([0, 2, 5] as $personas) {
        expect(fn () => $this->service->book($this->cliente, $mesaDe4, $this->turno, $this->manana, $personas))
            ->toThrow(InvalidPartySize::class);
    }

    expect($this->service->book($this->cliente, $mesaDe4, $this->turno, $this->manana, 3)->personas)->toBe(3);

    // La mesa de 2 (la de estas pruebas) admite 1 o 2. Otro cliente: uno solo no puede tener dos mesas en el mismo turno.
    $otro = User::factory()->cliente()->create();
    expect(fn () => $this->service->book($otro, $this->mesa, $this->turno, $this->manana, 3))
        ->toThrow(InvalidPartySize::class);
    expect($this->service->book($otro, $this->mesa, $this->turno, $this->manana, 1)->personas)->toBe(1);

    expect(Reserva::count())->toBe(2);
});

it('says the range of the table in the error message', function () {
    $mesaDe6 = Mesa::factory()->create(['capacidad' => 6]);

    expect(fn () => $this->service->book($this->cliente, $mesaDe6, $this->turno, $this->manana, 2))
        ->toThrow(InvalidPartySize::class, 'de 5 a 6 personas');
});

it('does not let another user cancel or cancel a seated reservation', function () {
    $reserva = $this->service->book($this->cliente, $this->mesa, $this->turno, $this->manana, 2);
    $intruso = User::factory()->cliente()->create();

    expect(fn () => $this->service->cancel($reserva, $intruso))
        ->toThrow(AuthorizationException::class);
    expect($reserva->fresh()->activa)->toBe(1);

    $this->travelTo(CarbonImmutable::parse('2027-01-11 19:05', 'America/Lima')); // solo se sienta una reserva de hoy: llegó el día
    $this->service->seat($reserva);

    expect(fn () => $this->service->cancel($reserva->fresh(), $this->cliente))
        ->toThrow(CancellationTooLate::class);
    expect($reserva->fresh()->estado->codigo)->toBe('sentada');
});

it('lets an administrador cancel any reservation even inside the 2 hour margin', function () {
    $hoy = CarbonImmutable::parse('2027-01-10', 'America/Lima');
    $inicio = CarbonImmutable::parse('2027-01-10 '.$this->turno->hora_inicio, 'America/Lima');
    $admin = User::factory()->administrador()->create();

    $reserva = $this->service->book($this->cliente, $this->mesa, $this->turno, $hoy, 2);
    $this->travelTo($inicio->subMinutes(30));

    $cancelada = $this->service->cancel($reserva, $admin);

    expect($cancelada->estado->codigo)->toBe('cancelada')
        ->and($cancelada->activa)->toBeNull();
});

it('marks a no show and frees the slot', function () {
    $hoy = CarbonImmutable::parse('2027-01-10', 'America/Lima');
    $reserva = $this->service->book($this->cliente, $this->mesa, $this->turno, $hoy, 2);

    // Ya empezó el turno (19:00): se puede marcar.
    $this->travelTo(CarbonImmutable::parse('2027-01-10 19:15', 'America/Lima'));
    $ausente = $this->service->markNoShow($reserva);

    expect($ausente->estado->codigo)->toBe('no_presentado')
        ->and($ausente->activa)->toBeNull();

    // La mesa quedó libre: ya no hay ninguna reserva activa para ella.
    expect(Reserva::where('mesa_id', $this->mesa->id)->where('activa', 1)->exists())->toBeFalse();
});

it('only marks a no show for today and once the shift has started', function () {
    $hoy = CarbonImmutable::parse('2027-01-10', 'America/Lima');
    $hoyReserva = $this->service->book($this->cliente, $this->mesa, $this->turno, $hoy, 2);
    $otraMesa = Mesa::factory()->create(['capacidad' => 2]);
    $mananaReserva = $this->service->book($this->cliente, $otraMesa, Turno::factory()->create(['hora_inicio' => '21:00:00', 'hora_fin' => '22:30:00']), $this->manana, 2);

    // 12:00: el turno de hoy todavía no empieza.
    expect(fn () => $this->service->markNoShow($hoyReserva))
        ->toThrow(DomainException::class, 'cuando el turno ya empezó');
    expect($hoyReserva->fresh()->activa)->toBe(1);

    // 23:00 de hoy: la reserva de mañana no es de hoy, así que tampoco se puede marcar.
    $this->travelTo(CarbonImmutable::parse('2027-01-10 23:00', 'America/Lima'));
    expect(fn () => $this->service->markNoShow($mananaReserva))
        ->toThrow(DomainException::class, 'de hoy');
    expect($mananaReserva->fresh()->activa)->toBe(1);
});

it('does not let a stale copy of a reservation overwrite a newer state', function () {
    $hoy = CarbonImmutable::parse('2027-01-10', 'America/Lima');
    $reserva = $this->service->book($this->cliente, $this->mesa, $this->turno, $hoy, 2);
    $copiaVieja = Reserva::with('estado')->findOrFail($reserva->id);   // dos mozos con la misma pantalla abierta

    $this->travelTo(CarbonImmutable::parse('2027-01-10 19:15', 'America/Lima'));
    $this->service->markNoShow($reserva);

    // La copia vieja todavía cree que está confirmada. Sentarla dejaría «sentada» con activa NULL: mesa libre con gente sentada.
    expect(fn () => $this->service->seat($copiaVieja))->toThrow(DomainException::class);

    $fila = Reserva::findOrFail($reserva->id);
    expect($fila->estado->codigo)->toBe('no_presentado')
        ->and($fila->activa)->toBeNull()
        ->and($fila->hora_llegada)->toBeNull();
});

it('does not let a stale copy cancel a reservation that was already seated', function () {
    $reserva = $this->service->book($this->cliente, $this->mesa, $this->turno, $this->manana, 2);
    $copiaVieja = Reserva::with('estado')->findOrFail($reserva->id);

    $this->travelTo(CarbonImmutable::parse('2027-01-11 19:05', 'America/Lima')); // solo se sienta una reserva de hoy: llegó el día
    $this->service->seat($reserva);

    expect(fn () => $this->service->cancel($copiaVieja, $this->cliente))->toThrow(CancellationTooLate::class);

    $fila = Reserva::findOrFail($reserva->id);
    expect($fila->estado->codigo)->toBe('sentada')
        ->and($fila->activa)->toBe(1);
});

it('does not let a client hold two tables in the same date and shift', function () {
    $this->service->book($this->cliente, $this->mesa, $this->turno, $this->manana, 2);
    $otraMesa = Mesa::factory()->create(['capacidad' => 2]);

    expect(fn () => $this->service->book($this->cliente, $otraMesa, $this->turno, $this->manana, 2))
        ->toThrow(UserAlreadyBooked::class, 'Ya tienes una reserva');

    expect(Reserva::count())->toBe(1);
});

it('lets the same client book another shift, another date, or again after cancelling', function () {
    $primera = $this->service->book($this->cliente, $this->mesa, $this->turno, $this->manana, 2);
    $otraMesa = Mesa::factory()->create(['capacidad' => 2]);
    $otroTurno = Turno::factory()->create(['hora_inicio' => '21:00:00', 'hora_fin' => '22:30:00']);
    $pasado = $this->manana->addDay();

    expect($this->service->book($this->cliente, $otraMesa, $otroTurno, $this->manana, 2)->exists)->toBeTrue();   // otro turno
    expect($this->service->book($this->cliente, $otraMesa, $this->turno, $pasado, 2)->exists)->toBeTrue();       // otra fecha

    $this->service->cancel($primera, $this->cliente);
    expect($this->service->book($this->cliente, $otraMesa, $this->turno, $this->manana, 2)->exists)->toBeTrue(); // tras cancelar
});

it('only seats or marks as no show a confirmed reservation', function () {
    $reserva = $this->service->book($this->cliente, $this->mesa, $this->turno, $this->manana, 2);
    $this->service->cancel($reserva, $this->cliente);

    expect(fn () => $this->service->seat($reserva->fresh()))->toThrow(DomainException::class);

    $this->travelTo(CarbonImmutable::parse('2027-01-11 12:00', 'America/Lima')); // el día de la reserva
    $otra = $this->service->book($this->cliente, $this->mesa, $this->turno, $this->manana, 2);
    $this->service->seat($otra);

    expect(fn () => $this->service->markNoShow($otra->fresh()))->toThrow(DomainException::class);
    expect($otra->fresh()->estado->codigo)->toBe('sentada')
        ->and($otra->fresh()->activa)->toBe(1);
});

it('does not disguise other database errors as TableAlreadyBooked', function () {
    // Una mesa que no existe en la base rompe la clave foránea (error 1452), no el índice único.
    $mesaFantasma = Mesa::factory()->make(['id' => 999999, 'capacidad' => 2]);

    expect(fn () => $this->service->book($this->cliente, $mesaFantasma, $this->turno, $this->manana, 2))
        ->toThrow(QueryException::class);
});
