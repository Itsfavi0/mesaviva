<?php

use App\Models\DiaAtencion;
use App\Models\EstadoReserva;
use App\Models\Mesa;
use App\Models\Reserva;
use App\Models\Turno;
use App\Models\User;
use Carbon\CarbonImmutable;

// «Hoy» de estas pruebas: domingo 10 de enero de 2027, 12:00 (hora de Lima).
beforeEach(function () {
    $this->seed();

    $this->hoy = CarbonImmutable::parse('2027-01-10 12:00', 'America/Lima');
    $this->travelTo($this->hoy);

    // Un turno propio de la prueba, con horas fijas: no depende de los turnos que siembre TurnoSeeder.
    $this->turno = Turno::factory()->create(['hora_inicio' => '19:00:00', 'hora_fin' => '20:30:00']);
    $this->mesa = Mesa::factory()->create(['capacidad' => 2]);
    $this->cliente = User::factory()->cliente()->create();

    $this->datos = fn (array $cambios = []) => $cambios + [
        'mesa_id' => $this->mesa->id,
        'turno_id' => $this->turno->id,
        'fecha' => '2027-01-11',
        'personas' => 2,
    ];

    $this->reservaDe = fn (User $user, array $extra = []) => Reserva::factory()->create($extra + [
        'user_id' => $user->id,
        'mesa_id' => $this->mesa->id,
        'turno_id' => $this->turno->id,
        'fecha_reserva' => '2027-01-11',
    ]);
});

it('creates a reservation and returns 201', function () {
    $this->actingAs($this->cliente)
        ->postJson('/reservas', ($this->datos)())
        ->assertCreated()
        ->assertJsonPath('estado', 'confirmada')
        ->assertJsonPath('mesa_id', $this->mesa->id)
        ->assertJsonPath('turno_id', $this->turno->id)
        ->assertJsonPath('fecha', '2027-01-11')
        ->assertJsonPath('personas', 2)
        ->assertJsonStructure(['id', 'estado', 'mesa_id', 'turno_id', 'fecha', 'personas']);

    $this->assertDatabaseHas('reservas', [
        'user_id' => $this->cliente->id,
        'mesa_id' => $this->mesa->id,
        'activa' => 1,
    ]);
});

it('ignores a user_id sent by the client', function () {
    $otro = User::factory()->cliente()->create();

    $this->actingAs($this->cliente)
        ->postJson('/reservas', ($this->datos)(['user_id' => $otro->id]))
        ->assertCreated();

    expect(Reserva::firstOrFail()->user_id)->toBe($this->cliente->id);
});

it('returns 409 when the table is already booked', function () {
    ($this->reservaDe)(User::factory()->cliente()->create());

    $this->actingAs($this->cliente)
        ->postJson('/reservas', ($this->datos)())
        ->assertConflict()
        ->assertJsonPath('message', fn (string $mensaje) => str_contains($mensaje, 'ya está reservada'));

    expect(Reserva::count())->toBe(1);
});

it('returns 409 when the client already has a reservation in that date and shift', function () {
    $this->actingAs($this->cliente)->postJson('/reservas', ($this->datos)())->assertCreated();
    $otraMesa = Mesa::factory()->create(['capacidad' => 2]);

    $this->actingAs($this->cliente)
        ->postJson('/reservas', ($this->datos)(['mesa_id' => $otraMesa->id]))
        ->assertConflict()
        ->assertJsonPath('message', fn (string $mensaje) => str_contains($mensaje, 'Ya tienes una reserva'));

    expect(Reserva::count())->toBe(1);
});

it('returns 422 for an invalid party size', function () {
    $this->actingAs($this->cliente)
        ->postJson('/reservas', ($this->datos)(['personas' => 0]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('personas');

    // Más personas que la capacidad de la mesa (2): lo decide el servicio.
    $this->actingAs($this->cliente)
        ->postJson('/reservas', ($this->datos)(['personas' => 3]))
        ->assertUnprocessable()
        ->assertJsonPath('message', fn (string $mensaje) => str_contains($mensaje, 'personas'));

    expect(Reserva::count())->toBe(0);
});

it('returns 422 when the group is too small for the table', function () {
    $mesaDe4 = Mesa::factory()->create(['capacidad' => 4]);

    // La mesa de 4 es para 3 o 4 personas: una pareja no la puede reservar.
    $this->actingAs($this->cliente)
        ->postJson('/reservas', ($this->datos)(['mesa_id' => $mesaDe4->id, 'personas' => 2]))
        ->assertUnprocessable()
        ->assertJsonPath('message', fn (string $mensaje) => str_contains($mensaje, 'de 3 a 4 personas'));

    $this->actingAs($this->cliente)
        ->postJson('/reservas', ($this->datos)(['mesa_id' => $mesaDe4->id, 'personas' => 3]))
        ->assertCreated();
});

it('returns 422 for a closed day and for a date outside the booking window', function () {
    DiaAtencion::where('dia_semana', 1)->update(['abierto' => false]); // lunes 11 de enero de 2027

    $this->actingAs($this->cliente)
        ->postJson('/reservas', ($this->datos)())
        ->assertUnprocessable()
        ->assertJsonPath('message', fn (string $mensaje) => str_contains($mensaje, 'no atiende'));

    $this->actingAs($this->cliente)
        ->postJson('/reservas', ($this->datos)(['fecha' => '2027-01-05']))
        ->assertUnprocessable()
        ->assertJsonPath('message', fn (string $mensaje) => str_contains($mensaje, 'No se puede reservar'));

    expect(Reserva::count())->toBe(0);
});

it('returns 422 when the body is incomplete or points to nothing', function () {
    $this->actingAs($this->cliente)->postJson('/reservas', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['mesa_id', 'turno_id', 'fecha', 'personas']);

    $this->actingAs($this->cliente)->postJson('/reservas', ($this->datos)(['mesa_id' => 999999, 'turno_id' => 999999]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['mesa_id', 'turno_id']);
});

it('rejects an inactive table or shift', function () {
    $mesaInactiva = Mesa::factory()->inactiva()->create();
    $turnoInactivo = Turno::factory()->create(['activo' => false]);

    $this->actingAs($this->cliente)
        ->postJson('/reservas', ($this->datos)(['mesa_id' => $mesaInactiva->id]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('mesa_id');

    $this->actingAs($this->cliente)
        ->postJson('/reservas', ($this->datos)(['turno_id' => $turnoInactivo->id]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('turno_id');

    expect(Reserva::count())->toBe(0);
});

it('forbids cancelling another user reservation', function () {
    $reserva = ($this->reservaDe)(User::factory()->cliente()->create());

    $this->actingAs($this->cliente)->deleteJson("/reservas/{$reserva->id}")->assertForbidden();

    expect($reserva->fresh()->activa)->toBe(1);
});

it('lets the owner cancel and frees the slot', function () {
    $reserva = ($this->reservaDe)($this->cliente);

    $this->actingAs($this->cliente)
        ->deleteJson("/reservas/{$reserva->id}")
        ->assertOk()
        ->assertJsonPath('estado', 'cancelada');

    expect($reserva->fresh()->activa)->toBeNull();

    $this->actingAs(User::factory()->cliente()->create())
        ->postJson('/reservas', ($this->datos)())
        ->assertCreated();
});

it('redirects back to mis-reservas with a message when a form cancels', function () {
    $reserva = ($this->reservaDe)($this->cliente);

    $this->actingAs($this->cliente)
        ->delete("/reservas/{$reserva->id}")
        ->assertRedirect(route('reservas.index'))
        ->assertSessionHas('status');
});

it('returns 422 when cancelling less than 2 hours before the shift', function () {
    $reserva = ($this->reservaDe)($this->cliente, ['fecha_reserva' => '2027-01-10']);
    $inicio = CarbonImmutable::parse('2027-01-10 '.$this->turno->hora_inicio, 'America/Lima');
    $this->travelTo($inicio->subHour());

    $this->actingAs($this->cliente)
        ->deleteJson("/reservas/{$reserva->id}")
        ->assertUnprocessable();

    expect($reserva->fresh()->activa)->toBe(1);
});

it('redirects back with an error when a form cancels too late', function () {
    $reserva = ($this->reservaDe)($this->cliente, ['fecha_reserva' => '2027-01-10']);
    $inicio = CarbonImmutable::parse('2027-01-10 '.$this->turno->hora_inicio, 'America/Lima');
    $this->travelTo($inicio->subHour());

    $this->actingAs($this->cliente)
        ->delete("/reservas/{$reserva->id}")
        ->assertRedirect(route('reservas.index'))
        ->assertSessionHas('error');

    expect($reserva->fresh()->activa)->toBe(1);
});

it('lets an administrador cancel another user reservation', function () {
    $reserva = ($this->reservaDe)($this->cliente);
    $admin = User::factory()->administrador()->create();

    $this->actingAs($admin)->deleteJson("/reservas/{$reserva->id}")->assertOk();

    expect($reserva->fresh()->activa)->toBeNull();
});

it('requires login', function () {
    $reserva = ($this->reservaDe)($this->cliente);

    $this->postJson('/reservas', ($this->datos)())->assertUnauthorized();
    $this->deleteJson("/reservas/{$reserva->id}")->assertUnauthorized();
    $this->get('/mis-reservas')->assertRedirect(route('login'));
});

it('limits creation to 10 requests per minute', function () {
    foreach (range(1, 10) as $intento) {
        $this->actingAs($this->cliente)->postJson('/reservas', ($this->datos)(['personas' => 0]))->assertUnprocessable();
    }

    $this->actingAs($this->cliente)->postJson('/reservas', ($this->datos)())->assertTooManyRequests();
});

it('lists only my reservations in mis-reservas', function () {
    $miMesa = Mesa::factory()->create(['numero' => 31, 'piso' => 2]);
    $otraMesa = Mesa::factory()->create(['numero' => 47]);
    ($this->reservaDe)($this->cliente, ['mesa_id' => $miMesa->id]);
    ($this->reservaDe)(User::factory()->cliente()->create(), ['mesa_id' => $otraMesa->id]);

    $this->actingAs($this->cliente)->get('/mis-reservas')
        ->assertOk()
        ->assertSee('Mesa 31')
        ->assertSee('Piso 2')
        ->assertDontSee('Mesa 47')
        ->assertSee('lunes 11 de enero de 2027');
});

it('offers to cancel only confirmed reservations', function () {
    $this->actingAs($this->cliente);
    ($this->reservaDe)($this->cliente, ['fecha_reserva' => '2027-01-12']);

    $this->get('/mis-reservas')->assertSee('Cancelar reserva');

    Reserva::query()->update(['estado_id' => EstadoReserva::where('codigo', 'cancelada')->value('id'), 'activa' => null]);

    $this->get('/mis-reservas')->assertDontSee('Cancelar reserva');
});

it('shows a message when there are no reservations', function () {
    $this->actingAs($this->cliente)->get('/mis-reservas')
        ->assertOk()
        ->assertSee('Todavía no tienes reservas');
});
