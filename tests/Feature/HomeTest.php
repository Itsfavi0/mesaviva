<?php

use App\Models\DiaAtencion;
use App\Models\Mesa;
use App\Models\Plato;
use App\Models\Reserva;
use App\Models\Turno;
use App\Models\User;
use Carbon\CarbonImmutable;

// «Ahora» de estas pruebas: jueves 7 de enero de 2027, 12:00 (hora de Lima). Los turnos sembrados son
// 19:00-20:30, 20:30-22:00 y 22:00-23:30, y el local abre los 7 días.
beforeEach(function () {
    $this->seed();

    $this->travelTo(CarbonImmutable::parse('2027-01-07 12:00', 'America/Lima'));
});

it('is a public page that anyone can open', function () {
    $this->get('/')
        ->assertOk()
        ->assertSeeText('Tu mesa, elegida con calma')
        ->assertSee('Reservar una mesa');
});

it('shows tonight with the free, reserved and taken tables of each shift', function () {
    $mesas = Mesa::factory()->count(4)->create();
    $primerTurno = Turno::orderBy('hora_inicio')->first();
    $cliente = User::factory()->cliente()->create();
    $otro = User::factory()->cliente()->create();

    Reserva::factory()->create(['user_id' => $cliente->id, 'mesa_id' => $mesas[0]->id, 'turno_id' => $primerTurno->id, 'fecha_reserva' => '2027-01-07']);
    Reserva::factory()->sentada()->create(['user_id' => $otro->id, 'mesa_id' => $mesas[1]->id, 'turno_id' => $primerTurno->id, 'fecha_reserva' => '2027-01-07']);

    $this->get('/')
        ->assertOk()
        ->assertSee('Esta noche')
        ->assertSeeInOrder(['Primer turno', '2 libres', '1 reservada', '1 ocupada'])
        ->assertSee('4 libres');
});

it('hides the shifts of today that have already ended', function () {
    Mesa::factory()->count(2)->create();
    $this->travelTo(CarbonImmutable::parse('2027-01-07 21:00', 'America/Lima'));

    $this->get('/')
        ->assertOk()
        ->assertSee('Esta noche')
        ->assertDontSee('Primer turno')
        ->assertSee('Segundo turno')
        ->assertSee('Tercer turno');
});

it('moves to tomorrow when every shift of today is over', function () {
    Mesa::factory()->count(2)->create();
    $this->travelTo(CarbonImmutable::parse('2027-01-07 23:45', 'America/Lima'));

    $this->get('/')
        ->assertOk()
        ->assertSee('Mañana')
        ->assertDontSee('Esta noche')
        ->assertSee('Primer turno');
});

it('skips the days the restaurant is closed', function () {
    Mesa::factory()->count(2)->create();
    DiaAtencion::where('dia_semana', 4)->update(['abierto' => false]); // jueves, el «hoy» de la prueba
    DiaAtencion::where('dia_semana', 5)->update(['abierto' => false]); // viernes

    $this->get('/')
        ->assertOk()
        ->assertDontSee('Esta noche')
        ->assertDontSee('Mañana')
        ->assertSee('sábado 9 de enero');
});

it('does not show a night when the restaurant has no open day or no shifts', function () {
    DiaAtencion::query()->update(['abierto' => false]);

    $this->get('/')->assertOk()->assertDontSee('Esta noche')->assertDontSee('Primer turno');

    DiaAtencion::query()->update(['abierto' => true]);
    Turno::query()->update(['activo' => false]);

    $this->get('/')->assertOk()->assertDontSee('Esta noche');
});

it('links each shift to the booking page with that day and shift', function () {
    Mesa::factory()->count(2)->create();
    $segundo = Turno::orderBy('hora_inicio')->skip(1)->first();

    $this->get('/')->assertOk()
        ->assertSee('fecha=2027-01-07&amp;turno='.$segundo->id, false);
});

it('shows the available dishes with their photo and category', function () {
    $this->get('/')
        ->assertOk()
        ->assertSee('Una carta de 30 platos')
        ->assertSee('Ceviche clásico de pesca del día')
        ->assertSee('images/menu/ceviche-clasico-de-pesca-del-dia.webp', false)
        ->assertSee('Postres');
});

it('does not show dishes that are unavailable', function () {
    Plato::where('nombre', 'Suspiro a la limeña')->update(['disponible' => false]);

    $this->get('/')
        ->assertOk()
        ->assertSee('Una carta de 29 platos')
        ->assertDontSee('Suspiro a la limeña');
});

it('still works with an empty menu and no tables', function () {
    Plato::query()->forceDelete();

    $this->get('/')
        ->assertOk()
        ->assertDontSee('Una carta de')
        ->assertSee('Reservar una mesa');
});

it('draws the salon of the floors with the current state of the tables', function () {
    $mesa = Mesa::factory()->create(['numero' => 3, 'piso' => 1, 'capacidad' => 2, 'forma' => 'redonda', 'pos_x' => 6, 'pos_z' => 8]);
    $cliente = User::factory()->cliente()->create();
    $primerTurno = Turno::orderBy('hora_inicio')->first();

    Reserva::factory()->create(['user_id' => $cliente->id, 'mesa_id' => $mesa->id, 'turno_id' => $primerTurno->id, 'fecha_reserva' => '2027-01-07']);

    $this->get('/')
        ->assertOk()
        ->assertSee('Dos pisos, cinco ambientes')
        ->assertSee('mesa-apartada', false)
        ->assertSee('plano-pared', false);
});
