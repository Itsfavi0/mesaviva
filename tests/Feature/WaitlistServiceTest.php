<?php

use App\Exceptions\Reservation\OutsideBookingWindow;
use App\Exceptions\Reservation\RestaurantClosed;
use App\Exceptions\Reservation\TooManyActiveReservations;
use App\Exceptions\Reservation\UserAlreadyBooked;
use App\Exceptions\Waitlist\AlreadyOnWaitlist;
use App\Exceptions\Waitlist\NoTableFits;
use App\Exceptions\Waitlist\TableStillAvailable;
use App\Models\DiaAtencion;
use App\Models\ListaEspera;
use App\Models\Mesa;
use App\Models\Reserva;
use App\Models\Turno;
use App\Models\User;
use App\Services\WaitlistService;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;

// «Hoy» de todas las pruebas: domingo 10 de enero de 2027, 12:00 (hora de Lima).
// El turno y la mesa son propios de la prueba: no dependen de lo que siembren los seeders.
beforeEach(function () {
    $this->seed();

    $this->travelTo(CarbonImmutable::parse('2027-01-10 12:00', 'America/Lima'));

    $this->lista = app(WaitlistService::class);
    $this->turno = Turno::factory()->create(['hora_inicio' => '19:00:00', 'hora_fin' => '20:30:00']);
    $this->mesa = Mesa::factory()->create(['capacidad' => 2]);
    $this->cliente = User::factory()->cliente()->create();
    $this->manana = CarbonImmutable::parse('2027-01-11', 'America/Lima');
});

/** Otro cliente toma la mesa: el turno queda lleno. */
function waitlistLlenarTurno(Mesa $mesa, Turno $turno, string $fecha = '2027-01-11'): Reserva
{
    return Reserva::factory()->create(['mesa_id' => $mesa->id, 'turno_id' => $turno->id, 'fecha_reserva' => $fecha, 'personas' => 2]);
}

it('joins the waitlist when no table is free for the party', function () {
    waitlistLlenarTurno($this->mesa, $this->turno);

    $espera = $this->lista->join($this->cliente, $this->turno, $this->manana, 2);

    expect($espera->exists)->toBeTrue()
        ->and($espera->estado)->toBe('esperando')
        ->and($espera->activa)->toBe(1)
        ->and($espera->personas)->toBe(2)
        ->and($espera->user_id)->toBe($this->cliente->id)
        ->and($espera->turno_id)->toBe($this->turno->id)
        ->and($espera->fecha_reserva->toDateString())->toBe('2027-01-11');
});

it('refuses while a table is still free', function () {
    expect(fn () => $this->lista->join($this->cliente, $this->turno, $this->manana, 2))
        ->toThrow(TableStillAvailable::class);

    expect(ListaEspera::count())->toBe(0);
});

it('refuses a party that fits no table', function () {
    // Solo hay una mesa de 2 (admite 1 o 2): un grupo de 8 no cabe en ninguna, ocupada o no.
    waitlistLlenarTurno($this->mesa, $this->turno);

    expect(fn () => $this->lista->join($this->cliente, $this->turno, $this->manana, 8))
        ->toThrow(NoTableFits::class);
});

it('refuses a client who already has a reservation in that shift', function () {
    $otraMesa = Mesa::factory()->create(['capacidad' => 2]);
    waitlistLlenarTurno($this->mesa, $this->turno);
    Reserva::factory()->create(['user_id' => $this->cliente->id, 'mesa_id' => $otraMesa->id, 'turno_id' => $this->turno->id, 'fecha_reserva' => '2027-01-11']);

    expect(fn () => $this->lista->join($this->cliente, $this->turno, $this->manana, 2))
        ->toThrow(UserAlreadyBooked::class);
});

it('refuses a second live entry for the same shift', function () {
    waitlistLlenarTurno($this->mesa, $this->turno);
    $this->lista->join($this->cliente, $this->turno, $this->manana, 2);

    expect(fn () => $this->lista->join($this->cliente, $this->turno, $this->manana, 2))
        ->toThrow(AlreadyOnWaitlist::class);

    expect(ListaEspera::count())->toBe(1);
});

it('refuses a closed day and a shift that already started', function () {
    waitlistLlenarTurno($this->mesa, $this->turno);
    DiaAtencion::where('dia_semana', $this->manana->dayOfWeek)->update(['abierto' => false]);

    expect(fn () => $this->lista->join($this->cliente, $this->turno, $this->manana, 2))
        ->toThrow(RestaurantClosed::class);

    // Hoy son las 12:00: un turno de las 11:00 ya empezó.
    $empezado = Turno::factory()->create(['hora_inicio' => '11:00:00', 'hora_fin' => '12:30:00']);

    expect(fn () => $this->lista->join($this->cliente, $empezado, CarbonImmutable::parse('2027-01-10', 'America/Lima'), 2))
        ->toThrow(OutsideBookingWindow::class);
});

it('lets the owner leave and then join again', function () {
    waitlistLlenarTurno($this->mesa, $this->turno);
    $espera = $this->lista->join($this->cliente, $this->turno, $this->manana, 2);

    $salida = $this->lista->leave($espera, $this->cliente);

    expect($salida->estado)->toBe('cancelada')->and($salida->activa)->toBeNull();

    $otra = $this->lista->join($this->cliente, $this->turno, $this->manana, 2);

    expect($otra->id)->not->toBe($espera->id)->and($otra->estado)->toBe('esperando');
});

it('does not let another client leave someone else\'s entry', function () {
    waitlistLlenarTurno($this->mesa, $this->turno);
    $espera = $this->lista->join($this->cliente, $this->turno, $this->manana, 2);
    $otro = User::factory()->cliente()->create();

    expect(fn () => $this->lista->leave($espera, $otro))->toThrow(AuthorizationException::class);

    expect($espera->fresh()->estado)->toBe('esperando');
});

it('does not close an entry that already ended', function () {
    $espera = ListaEspera::factory()->atendida()->create(['user_id' => $this->cliente->id, 'turno_id' => $this->turno->id, 'fecha_reserva' => '2027-01-11']);

    expect(fn () => $this->lista->leave($espera, $this->cliente))->toThrow(DomainException::class, 'terminó');
});

it('lists only live entries whose shift can still be booked, in date order', function () {
    $empezado = Turno::factory()->create(['hora_inicio' => '11:00:00', 'hora_fin' => '12:30:00']);
    $propia = fn (array $datos) => ListaEspera::factory()->create(['user_id' => $this->cliente->id] + $datos);

    $pasada = $propia(['turno_id' => $this->turno->id, 'fecha_reserva' => '2027-01-09']);
    $yaEmpezo = $propia(['turno_id' => $empezado->id, 'fecha_reserva' => '2027-01-10']);
    $lejana = $propia(['turno_id' => $this->turno->id, 'fecha_reserva' => '2027-01-13']);
    $proxima = $propia(['turno_id' => $this->turno->id, 'fecha_reserva' => '2027-01-11']);
    ListaEspera::factory()->cancelada()->create(['user_id' => $this->cliente->id, 'turno_id' => $this->turno->id, 'fecha_reserva' => '2027-01-12']);
    ListaEspera::factory()->create(['turno_id' => $this->turno->id, 'fecha_reserva' => '2027-01-11']); // de otro cliente

    $pendientes = $this->lista->pendientesDe($this->cliente);

    expect($pendientes->pluck('id')->all())->toBe([$proxima->id, $lejana->id])
        ->and($pendientes->first()->relationLoaded('turno'))->toBeTrue()
        ->and($pendientes->pluck('id'))->not->toContain($pasada->id, $yaEmpezo->id);
});

it('refuses a client who already has the maximum of pending reservations', function () {
    // Sin este tope, quien no puede reservar se llevaría el único aviso de una cancelación.
    config(['mesaviva.max_reservas_activas' => 1]);
    waitlistLlenarTurno($this->mesa, $this->turno);
    Reserva::factory()->create([
        'user_id' => $this->cliente->id,
        'mesa_id' => Mesa::factory()->create(['capacidad' => 2])->id,
        'turno_id' => Turno::factory()->create(['hora_inicio' => '12:00:00', 'hora_fin' => '13:30:00'])->id,
        'fecha_reserva' => '2027-01-12',
        'personas' => 2,
    ]);

    expect(fn () => $this->lista->join($this->cliente, $this->turno, $this->manana, 2))
        ->toThrow(TooManyActiveReservations::class);

    expect(ListaEspera::count())->toBe(0);
});

it('lets a notified client whose table was taken join the line again, at the end', function () {
    // La espera avisada ya se usó: si la mesa liberada se la llevó otra persona, volver a anotarse cierra la vieja y arma una nueva.
    waitlistLlenarTurno($this->mesa, $this->turno);
    $vieja = $this->lista->join($this->cliente, $this->turno, $this->manana, 2);
    ListaEspera::whereKey($vieja->id)->update(['estado' => 'avisada', 'avisada_en' => now()]);
    $otro = $this->lista->join(User::factory()->cliente()->create(), $this->turno, $this->manana, 2);

    $nueva = $this->lista->join($this->cliente, $this->turno, $this->manana, 2);

    expect($nueva->id)->toBeGreaterThan($otro->id)
        ->and($nueva->estado)->toBe('esperando')
        ->and($nueva->activa)->toBe(1)
        ->and($vieja->fresh()->estado)->toBe('cancelada')
        ->and($vieja->fresh()->activa)->toBeNull();
});
