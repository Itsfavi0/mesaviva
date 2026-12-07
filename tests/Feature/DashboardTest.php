<?php

use App\Models\Mesa;
use App\Models\Plato;
use App\Models\Reserva;
use App\Models\Turno;
use App\Models\User;
use App\Models\Zona;
use Carbon\CarbonImmutable;

// «Hoy» de estas pruebas: domingo 10 de enero de 2027, 12:00 (hora de Lima).
beforeEach(function () {
    $this->seed();

    $this->travelTo(CarbonImmutable::parse('2027-01-10 12:00', 'America/Lima'));
});

it('sends visitors to the login page', function () {
    $this->get('/dashboard')->assertRedirect('/login');
});

it('greets the user by first name', function () {
    $cliente = User::factory()->cliente()->create(['name' => 'Ana Torres']);

    $this->actingAs($cliente)->get('/dashboard')
        ->assertOk()
        ->assertSeeText('Hola, Ana');
});

it('offers a client to book when there is no upcoming reservation', function () {
    $cliente = User::factory()->cliente()->create();

    $this->actingAs($cliente)->get('/dashboard')
        ->assertOk()
        ->assertSee('Todavía no tienes una reserva próxima')
        ->assertSee('Reservar una mesa')
        ->assertDontSee('Mesas de hoy')
        ->assertDontSee('Pedidos en cocina');
});

it('shows a client their next reservation', function () {
    $cliente = User::factory()->cliente()->create();
    $mesa = Mesa::factory()->create(['numero' => 7, 'zona_id' => Zona::firstOrCreate(['nombre' => 'Ventanal'])->id]);

    Reserva::factory()->create([
        'user_id' => $cliente->id,
        'mesa_id' => $mesa->id,
        'fecha_reserva' => '2027-01-12',
    ]);

    $this->actingAs($cliente)->get('/dashboard')
        ->assertOk()
        ->assertSee('Tu próxima reserva')
        ->assertSee('Mesa 7')
        ->assertSee('Ventanal')
        ->assertDontSee('Todavía no tienes una reserva próxima');
});

it('picks the soonest reservation for the ticket, lists the later ones and ignores cancelled and past ones', function () {
    $cliente = User::factory()->cliente()->create();
    $zona = Zona::firstOrCreate(['nombre' => 'Ventanal']);

    $lejana = Mesa::factory()->create(['numero' => 31, 'zona_id' => $zona->id]);
    $cercana = Mesa::factory()->create(['numero' => 32, 'zona_id' => $zona->id]);
    $cancelada = Mesa::factory()->create(['numero' => 33, 'zona_id' => $zona->id]);
    $pasada = Mesa::factory()->create(['numero' => 34, 'zona_id' => $zona->id]);

    Reserva::factory()->create(['user_id' => $cliente->id, 'mesa_id' => $lejana->id, 'fecha_reserva' => '2027-01-20']);
    Reserva::factory()->create(['user_id' => $cliente->id, 'mesa_id' => $cercana->id, 'fecha_reserva' => '2027-01-13']);
    Reserva::factory()->cancelada()->create(['user_id' => $cliente->id, 'mesa_id' => $cancelada->id, 'fecha_reserva' => '2027-01-11']);
    Reserva::factory()->create(['user_id' => $cliente->id, 'mesa_id' => $pasada->id, 'fecha_reserva' => '2027-01-05']);

    $this->actingAs($cliente)->get('/dashboard')
        ->assertOk()
        ->assertSee('Mesa 32')
        ->assertSeeInOrder(['Mesa 32', 'Tus próximas reservas', 'Mesa 31'])
        ->assertDontSee('Mesa 33')
        ->assertDontSee('Mesa 34');
});

it('does not show one client the reservation of another', function () {
    $cliente = User::factory()->cliente()->create();
    $otro = User::factory()->cliente()->create();
    $mesa = Mesa::factory()->create(['numero' => 41, 'zona_id' => Zona::firstOrCreate(['nombre' => 'Ventanal'])->id]);

    Reserva::factory()->create(['user_id' => $otro->id, 'mesa_id' => $mesa->id, 'fecha_reserva' => '2027-01-12']);

    $this->actingAs($cliente)->get('/dashboard')
        ->assertOk()
        ->assertDontSee('Mesa 41')
        ->assertSee('Todavía no tienes una reserva próxima');
});

it('gives personal the tables and kitchen shortcuts and not the admin ones', function () {
    $personal = User::factory()->personal()->create();

    $this->actingAs($personal)->get('/dashboard')
        ->assertOk()
        ->assertSee('Mesas de hoy')
        ->assertSee('Pedidos en cocina')
        ->assertDontSee('Administrar el menú')
        ->assertDontSee('Administrar el local');
});

it('gives the administrador every shortcut', function () {
    $admin = User::factory()->administrador()->create();

    $this->actingAs($admin)->get('/dashboard')
        ->assertOk()
        ->assertSee('Mesas de hoy')
        ->assertSee('Pedidos en cocina')
        ->assertSee('Administrar el menú')
        ->assertSee('Administrar el local');
});

it('shows the next reservation as a ticket with the table, the shift, a countdown and the cancel deadline', function () {
    $cliente = User::factory()->cliente()->create();
    $mesa = Mesa::factory()->create(['numero' => 7, 'piso' => 1, 'zona_id' => Zona::firstOrCreate(['nombre' => 'Ventanal'])->id]);
    $primerTurno = Turno::orderBy('hora_inicio')->first(); // 19:00

    Reserva::factory()->create([
        'user_id' => $cliente->id, 'mesa_id' => $mesa->id, 'turno_id' => $primerTurno->id,
        'fecha_reserva' => '2027-01-10', 'personas' => 4,
    ]);

    $this->actingAs($cliente)->get('/dashboard')
        ->assertOk()
        ->assertSee('Hoy, primer turno')
        ->assertSee('en 7 h')
        ->assertSee('Puedes cancelar hasta las 17:00')
        ->assertSee('4 personas')
        ->assertSee('plano-halo', false);
});

it('counts the days when the reservation is not today', function () {
    $cliente = User::factory()->cliente()->create();
    $mesa = Mesa::factory()->create(['numero' => 7, 'piso' => 1]);
    $primerTurno = Turno::orderBy('hora_inicio')->first();

    Reserva::factory()->create(['user_id' => $cliente->id, 'mesa_id' => $mesa->id, 'turno_id' => $primerTurno->id, 'fecha_reserva' => '2027-01-11']);

    $this->actingAs($cliente)->get('/dashboard')->assertOk()->assertSee('Mañana, primer turno')->assertSee('en 1 día');

    Reserva::query()->update(['fecha_reserva' => '2027-01-13']);

    $this->actingAs($cliente)->get('/dashboard')->assertOk()->assertSee('en 3 días');
});

it('says the shift already started and offers no cancel deadline', function () {
    $cliente = User::factory()->cliente()->create();
    $mesa = Mesa::factory()->create(['numero' => 7, 'piso' => 1]);
    $primerTurno = Turno::orderBy('hora_inicio')->first();
    Reserva::factory()->create(['user_id' => $cliente->id, 'mesa_id' => $mesa->id, 'turno_id' => $primerTurno->id, 'fecha_reserva' => '2027-01-10']);

    $this->travelTo(CarbonImmutable::parse('2027-01-10 19:30', 'America/Lima'));

    $this->actingAs($cliente)->get('/dashboard')
        ->assertOk()
        ->assertSee('Tu turno ya empezó')
        ->assertDontSee('Puedes cancelar');
});

it('tells a seated client which table they are at', function () {
    $cliente = User::factory()->cliente()->create();
    $mesa = Mesa::factory()->create(['numero' => 7, 'piso' => 1, 'zona_id' => Zona::firstOrCreate(['nombre' => 'Ventanal'])->id]);
    $primerTurno = Turno::orderBy('hora_inicio')->first();
    Reserva::factory()->sentada()->create(['user_id' => $cliente->id, 'mesa_id' => $mesa->id, 'turno_id' => $primerTurno->id, 'fecha_reserva' => '2027-01-10']);

    $this->actingAs($cliente)->get('/dashboard')
        ->assertOk()
        ->assertSee('Estás en la mesa 7')
        ->assertSee('Pedir a la cocina')
        ->assertDontSee('Puedes cancelar');
});

it('lists the other upcoming reservations under the ticket, soonest first', function () {
    $cliente = User::factory()->cliente()->create();
    $primerTurno = Turno::orderBy('hora_inicio')->first();

    foreach ([[51, '2027-01-12'], [52, '2027-01-18'], [53, '2027-01-15']] as [$numero, $fecha]) {
        $mesa = Mesa::factory()->create(['numero' => $numero, 'zona_id' => Zona::firstOrCreate(['nombre' => 'Ventanal'])->id]);
        Reserva::factory()->create(['user_id' => $cliente->id, 'mesa_id' => $mesa->id, 'turno_id' => $primerTurno->id, 'fecha_reserva' => $fecha]);
    }

    $this->actingAs($cliente)->get('/dashboard')
        ->assertOk()
        ->assertSeeInOrder(['Mesa 51', 'Tus próximas reservas', 'Mesa 53', 'Mesa 52']);
});

it('does not show the list of upcoming reservations when there is only the ticket', function () {
    $cliente = User::factory()->cliente()->create();
    $mesa = Mesa::factory()->create(['numero' => 7]);
    Reserva::factory()->create(['user_id' => $cliente->id, 'mesa_id' => $mesa->id, 'fecha_reserva' => '2027-01-12']);

    $this->actingAs($cliente)->get('/dashboard')->assertOk()->assertDontSee('Tus próximas reservas');
});

it('counts the visits the client has completed', function () {
    $cliente = User::factory()->cliente()->create();
    $otro = User::factory()->cliente()->create();
    $mesas = Mesa::factory()->count(3)->create();

    Reserva::factory()->completada()->create(['user_id' => $cliente->id, 'mesa_id' => $mesas[0]->id, 'fecha_reserva' => '2027-01-02']);
    Reserva::factory()->completada()->create(['user_id' => $cliente->id, 'mesa_id' => $mesas[1]->id, 'fecha_reserva' => '2027-01-04']);
    Reserva::factory()->completada()->create(['user_id' => $otro->id, 'mesa_id' => $mesas[2]->id, 'fecha_reserva' => '2027-01-05']);
    Reserva::factory()->cancelada()->create(['user_id' => $cliente->id, 'mesa_id' => $mesas[2]->id, 'fecha_reserva' => '2027-01-03']);

    $this->actingAs($cliente)->get('/dashboard')->assertOk()->assertSee('2 visitas');
});

it('suggests dishes from the menu with their photo and leaves out the unavailable ones', function () {
    $cliente = User::factory()->cliente()->create();
    Plato::query()->update(['disponible' => false]);
    Plato::where('nombre', 'Suspiro a la limeña')->update(['disponible' => true]);

    $this->actingAs($cliente)->get('/dashboard')
        ->assertOk()
        ->assertSee('De la carta')
        ->assertSee('Suspiro a la limeña')
        ->assertSee('images/menu/suspiro-a-la-limena.webp', false)
        ->assertDontSee('Ceviche clásico de pesca del día');
});

it('shows four dishes and changes them from one day to the next', function () {
    $cliente = User::factory()->cliente()->create();

    $hoy = $this->actingAs($cliente)->get('/dashboard')->assertOk()->getContent();
    $this->travelTo(CarbonImmutable::parse('2027-01-11 12:00', 'America/Lima'));
    $manana = $this->actingAs($cliente)->get('/dashboard')->assertOk()->getContent();

    expect(substr_count($hoy, 'images/menu/'))->toBe(4)
        ->and(substr_count($manana, 'images/menu/'))->toBe(4)
        ->and(preg_match_all('/images\/menu\/[a-z-]+\.webp/', $hoy, $a) && preg_match_all('/images\/menu\/[a-z-]+\.webp/', $manana, $b) && $a[0] !== $b[0])->toBeTrue();
});

it('skips the dishes section when the menu is empty', function () {
    $cliente = User::factory()->cliente()->create();
    Plato::query()->forceDelete();

    $this->actingAs($cliente)->get('/dashboard')->assertOk()->assertDontSee('De la carta');
});

it('offers the shifts of the next days to choose, with the free tables of each one', function () {
    $cliente = User::factory()->cliente()->create();
    $mesas = Mesa::factory()->count(3)->create();
    $primerTurno = Turno::orderBy('hora_inicio')->first();
    $otro = User::factory()->cliente()->create();

    Reserva::factory()->create(['user_id' => $otro->id, 'mesa_id' => $mesas[0]->id, 'turno_id' => $primerTurno->id, 'fecha_reserva' => '2027-01-10']);

    $this->actingAs($cliente)->get('/dashboard')
        ->assertOk()
        ->assertSee('Reserva tu próxima visita')
        ->assertSee('Esta noche')
        ->assertSee('Mañana')
        ->assertSee('2 libres')
        ->assertSee('3 libres')
        ->assertSee('fecha=2027-01-10&amp;turno='.$primerTurno->id, false)
        ->assertSee('fecha=2027-01-11&amp;turno='.$primerTurno->id, false);
});

it('marks a shift as full when no table is left', function () {
    $cliente = User::factory()->cliente()->create();
    $otro = User::factory()->cliente()->create();
    $mesa = Mesa::factory()->create();
    $primerTurno = Turno::orderBy('hora_inicio')->first();

    Reserva::factory()->create(['user_id' => $otro->id, 'mesa_id' => $mesa->id, 'turno_id' => $primerTurno->id, 'fecha_reserva' => '2027-01-10']);

    $this->actingAs($cliente)->get('/dashboard')->assertOk()->assertSee('Completo');
});

it('hides the shifts of today that already ended', function () {
    $cliente = User::factory()->cliente()->create();
    Mesa::factory()->count(2)->create();
    $primerTurno = Turno::orderBy('hora_inicio')->first();
    $this->travelTo(CarbonImmutable::parse('2027-01-10 21:00', 'America/Lima'));

    $this->actingAs($cliente)->get('/dashboard')
        ->assertOk()
        ->assertDontSee('fecha=2027-01-10&amp;turno='.$primerTurno->id, false)
        ->assertSee('fecha=2027-01-11&amp;turno='.$primerTurno->id, false);
});

it('does not offer shifts when the restaurant has no open day', function () {
    $cliente = User::factory()->cliente()->create();
    App\Models\DiaAtencion::query()->update(['abierto' => false]);

    $this->actingAs($cliente)->get('/dashboard')->assertOk()->assertDontSee('Reserva tu próxima visita');
});

it('explains the shifts and the booking and cancelling rules', function () {
    $cliente = User::factory()->cliente()->create();

    $this->actingAs($cliente)->get('/dashboard')
        ->assertOk()
        ->assertSee('19:00 – 20:30')
        ->assertSee('hasta 30 días antes')
        ->assertSee('hasta 2 horas antes');
});
