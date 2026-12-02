<?php

use App\Models\Mesa;
use App\Models\Reserva;
use App\Models\Turno;
use App\Models\User;
use App\Services\AvailabilityService;
use Carbon\CarbonImmutable;

// «Hoy» de estas pruebas: domingo 10 de enero de 2027, 19:30 (hora de Lima), dentro del primer turno.
// Los turnos son de la prueba, con horas fijas (19:00, 20:30 y 22:00): no dependen de TurnoSeeder,
// así que las pruebas no se rompen cuando Renzo entregue los turnos definitivos (R1).
beforeEach(function () {
    $this->seed();

    $this->travelTo(CarbonImmutable::parse('2027-01-10 19:30', 'America/Lima'));

    Turno::query()->delete();
    $this->turnos = collect([['19:00:00', '20:30:00'], ['20:30:00', '22:00:00'], ['22:00:00', '23:30:00']])
        ->map(fn (array $horas) => Turno::factory()->create(['hora_inicio' => $horas[0], 'hora_fin' => $horas[1]]))
        ->values();

    $this->personal = User::factory()->personal()->create();
    $this->cliente = User::factory()->cliente()->create(['name' => 'Ana Quispe']);

    $this->mesa = fn (int $numero, array $extra = []) => Mesa::factory()->create(['numero' => $numero, 'capacidad' => 4] + $extra);

    // Una reserva de hoy en el turno indicado (por defecto el primero). `$estado` es un estado con nombre de la factory.
    // Cada reserva es de un cliente nuevo, porque un cliente no puede tener dos mesas en el mismo turno;
    // para usar a Ana se pasa `['user_id' => $this->cliente->id]`.
    $this->reservar = function (Mesa $mesa, ?string $estado = null, array $extra = []) {
        $factory = Reserva::factory();

        if ($estado !== null) {
            $factory = $factory->{$estado}();
        }

        return $factory->create($extra + [
            'mesa_id' => $mesa->id,
            'turno_id' => $this->turnos[0]->id,
            'fecha_reserva' => '2027-01-10',
            'personas' => 4,
        ]);
    };
});

it('lists today tables with their state for personal', function () {
    ($this->mesa)(1);
    ($this->reservar)(($this->mesa)(2), null, ['user_id' => $this->cliente->id]);
    ($this->reservar)(($this->mesa)(3), 'sentada');

    $this->actingAs($this->personal)->get('/mesas')
        ->assertOk()
        ->assertSee('Mesas de hoy')
        ->assertSeeInOrder(['Mesa 1', 'libre', 'Mesa 2', 'apartada', 'Ana Quispe', 'Mesa 3', 'ocupada']);
});

it('groups the tables by floor', function () {
    ($this->mesa)(1, ['piso' => 1]);
    ($this->mesa)(2, ['piso' => 2]);

    $this->actingAs($this->personal)->get('/mesas')
        ->assertOk()
        ->assertSeeInOrder(['Piso 1', 'Mesa 1', 'Piso 2', 'Mesa 2']);
});

it('shows the current shift by default and the chosen one when asked', function () {
    $mesa = ($this->mesa)(1);
    ($this->reservar)($mesa, null, ['turno_id' => $this->turnos[1]->id, 'user_id' => User::factory()->cliente()->create(['name' => 'Luis Mamani'])->id]);

    // 19:30: estamos en el primer turno, la reserva de Luis es del segundo.
    $this->actingAs($this->personal)->get('/mesas')->assertOk()->assertDontSee('Luis Mamani');

    $this->actingAs($this->personal)->get('/mesas?turno_id='.$this->turnos[1]->id)->assertOk()->assertSee('Luis Mamani');

    // 21:00: el turno en curso pasa a ser el segundo.
    $this->travelTo(CarbonImmutable::parse('2027-01-10 21:00', 'America/Lima'));
    $this->actingAs($this->personal)->get('/mesas')->assertOk()->assertSee('Luis Mamani');
});

it('falls back to the next and then the last shift outside the opening hours', function () {
    $mesa = ($this->mesa)(1);
    ($this->reservar)($mesa, null, ['turno_id' => $this->turnos[0]->id, 'user_id' => $this->cliente->id]);

    // 12:00 (antes de abrir): se ve el próximo turno, el primero.
    $this->travelTo(CarbonImmutable::parse('2027-01-10 12:00', 'America/Lima'));
    $this->actingAs($this->personal)->get('/mesas')->assertSee('Ana Quispe');

    // 23:45 (después del último turno): se ve el último, donde no hay reservas.
    $this->travelTo(CarbonImmutable::parse('2027-01-10 23:45', 'America/Lima'));
    $this->actingAs($this->personal)->get('/mesas')->assertOk()->assertDontSee('Ana Quispe');
});

it('only shows today reservations', function () {
    ($this->reservar)(($this->mesa)(1), null, ['fecha_reserva' => '2027-01-11', 'user_id' => $this->cliente->id]);

    $this->actingAs($this->personal)->get('/mesas')->assertOk()->assertDontSee('Ana Quispe');
});

it('builds the staff list with the reservation of each table', function () {
    $mesaLibre = ($this->mesa)(1);
    $reserva = ($this->reservar)(($this->mesa)(2), null, ['user_id' => $this->cliente->id]);

    $lista = (new AvailabilityService)->forStaff(CarbonImmutable::parse('2027-01-10'), $this->turnos[0]);

    expect($lista->pluck('estado', 'numero')->all())->toBe([1 => 'libre', 2 => 'apartada'])
        ->and($lista[0]['reserva'])->toBeNull()
        ->and($lista[1]['reserva'])->toBe([
            'id' => $reserva->id,
            'cliente' => 'Ana Quispe',
            'personas' => 4,
            'estado' => 'confirmada',
            'hora_llegada' => null,
        ]);
});

it('does not hide a table because the group is too small for it', function () {
    // El personal ve las 4 mesas aunque no haya un tamaño de grupo: no existe el estado no_cabe aquí.
    foreach ([2, 4, 6, 8] as $indice => $capacidad) {
        ($this->mesa)($indice + 1, ['capacidad' => $capacidad]);
    }

    $lista = (new AvailabilityService)->forStaff(CarbonImmutable::parse('2027-01-10'), $this->turnos[0]);

    expect($lista->pluck('estado')->unique()->all())->toBe(['libre']);
});

it('seats a confirmed reservation', function () {
    $reserva = ($this->reservar)(($this->mesa)(1));

    $this->actingAs($this->personal)
        ->patch("/reservas/{$reserva->id}/sentar")
        ->assertRedirect(route('mesas.index'))
        ->assertSessionHas('status');

    expect($reserva->fresh()->estado->codigo)->toBe('sentada')
        ->and($reserva->fresh()->hora_llegada)->not->toBeNull()
        ->and($reserva->fresh()->activa)->toBe(1);
});

it('seats through JSON and answers with the new state', function () {
    $reserva = ($this->reservar)(($this->mesa)(1));

    $this->actingAs($this->personal)
        ->patchJson("/reservas/{$reserva->id}/sentar")
        ->assertOk()
        ->assertJsonPath('estado', 'sentada')
        ->assertJsonPath('id', $reserva->id);
});

it('marks a no show and frees the table', function () {
    $mesa = ($this->mesa)(1);
    $reserva = ($this->reservar)($mesa);

    $this->actingAs($this->personal)
        ->patch("/reservas/{$reserva->id}/no-presentado")
        ->assertRedirect(route('mesas.index'));

    expect($reserva->fresh()->estado->codigo)->toBe('no_presentado')
        ->and($reserva->fresh()->activa)->toBeNull();

    $this->actingAs($this->personal)->get('/mesas')->assertSee('libre');
});

it('does not allow a no show before the shift starts or for another day', function () {
    $reserva = ($this->reservar)(($this->mesa)(1));
    $deManana = ($this->reservar)(($this->mesa)(2), null, ['fecha_reserva' => '2027-01-11']);

    // 12:00: el turno de las 19:00 todavía no empieza. La pantalla ofrece «Sentar» pero no «No se presentó».
    $this->travelTo(CarbonImmutable::parse('2027-01-10 12:00', 'America/Lima'));
    $this->actingAs($this->personal)->get('/mesas')->assertSee('Sentar')->assertDontSee('No se presentó');

    $this->actingAs($this->personal)->patchJson("/reservas/{$reserva->id}/no-presentado")
        ->assertConflict()
        ->assertJsonPath('message', fn (string $mensaje) => str_contains($mensaje, 'cuando el turno ya empezó'));

    // Aunque ya empezó el turno, una reserva de otro día no se puede marcar.
    $this->travelTo(CarbonImmutable::parse('2027-01-10 19:30', 'America/Lima'));
    $this->actingAs($this->personal)->patchJson("/reservas/{$deManana->id}/no-presentado")
        ->assertConflict()
        ->assertJsonPath('message', fn (string $mensaje) => str_contains($mensaje, 'de hoy'));

    expect($reserva->fresh()->activa)->toBe(1)
        ->and($deManana->fresh()->activa)->toBe(1);
});

it('disables the buttons while a form is being sent, so a double click does not repeat the action', function () {
    ($this->reservar)(($this->mesa)(1), null, ['user_id' => $this->cliente->id]);

    $this->actingAs($this->personal)->get('/mesas')->assertSee('x-bind:disabled="enviando"', false);
    $this->actingAs($this->cliente)->get('/mis-reservas')->assertSee('x-bind:disabled="enviando"', false);
});

it('returns 409 when the reservation is not confirmed any more', function () {
    $reserva = ($this->reservar)(($this->mesa)(1), 'sentada');

    $this->actingAs($this->personal)
        ->patchJson("/reservas/{$reserva->id}/sentar")
        ->assertConflict()
        ->assertJsonPath('message', fn (string $mensaje) => str_contains($mensaje, 'confirmada'));

    $this->actingAs($this->personal)
        ->patchJson("/reservas/{$reserva->id}/no-presentado")
        ->assertConflict();

    expect($reserva->fresh()->estado->codigo)->toBe('sentada');
});

it('redirects back with an error when a form acts on a reservation that is not confirmed', function () {
    $reserva = ($this->reservar)(($this->mesa)(1), 'sentada');

    $this->actingAs($this->personal)
        ->patch("/reservas/{$reserva->id}/sentar")
        ->assertRedirect(route('mesas.index'))
        ->assertSessionHas('error');
});

it('offers the buttons only for confirmed reservations', function () {
    ($this->reservar)(($this->mesa)(1));

    $this->actingAs($this->personal)->get('/mesas')
        ->assertSee('Sentar')
        ->assertSee('No se presentó');

    Reserva::query()->update(['estado_id' => App\Models\EstadoReserva::where('codigo', 'sentada')->value('id')]);

    $this->actingAs($this->personal)->get('/mesas')
        ->assertDontSee('No se presentó')
        ->assertDontSee('Sentar');
});

it('forbids a cliente to see the tables or to seat', function () {
    $reserva = ($this->reservar)(($this->mesa)(1));

    $this->actingAs($this->cliente)->get('/mesas')->assertForbidden();
    $this->actingAs($this->cliente)->patch("/reservas/{$reserva->id}/sentar")->assertForbidden();
    $this->actingAs($this->cliente)->patch("/reservas/{$reserva->id}/no-presentado")->assertForbidden();

    expect($reserva->fresh()->estado->codigo)->toBe('confirmada');
});

it('redirects guests to the login page', function () {
    $reserva = ($this->reservar)(($this->mesa)(1));

    $this->get('/mesas')->assertRedirect(route('login'));
    $this->patch("/reservas/{$reserva->id}/sentar")->assertRedirect(route('login'));
});

it('lets an administrador use the staff view', function () {
    $reserva = ($this->reservar)(($this->mesa)(1));
    $admin = User::factory()->administrador()->create();

    $this->actingAs($admin)->get('/mesas')->assertOk();
    $this->actingAs($admin)->patch("/reservas/{$reserva->id}/sentar")->assertRedirect(route('mesas.index'));
});

it('shows the staff link in the menu only to personal and administrador', function () {
    $this->actingAs($this->cliente)->get('/mis-reservas')->assertDontSee('Mesas de hoy');
    $this->actingAs($this->personal)->get('/mis-reservas')->assertSee('Mesas de hoy');
});
