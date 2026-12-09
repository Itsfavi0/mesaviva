<?php

use App\Exceptions\Reservation\RestaurantClosed;
use App\Models\DiaAtencion;
use App\Models\Mesa;
use App\Models\Reserva;
use App\Models\Turno;
use App\Models\User;
use App\Models\Zona;
use App\Services\ReservationService;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

// «Hoy»: domingo 10 de enero de 2027, 12:00 (hora de Lima).
beforeEach(function () {
    $this->seed();

    $this->travelTo(CarbonImmutable::parse('2027-01-10 12:00', 'America/Lima'));

    // Los siete días abiertos, sin depender de lo que decida R1 para el seeder.
    DiaAtencion::query()->update(['abierto' => true]);

    $this->admin = User::factory()->administrador()->create();
    $this->zona = Zona::where('nombre', 'Salón')->firstOrFail();
    $this->turno = Turno::factory()->create(['hora_inicio' => '19:00:00', 'hora_fin' => '20:30:00']);
    $this->mesa = Mesa::factory()->create(['capacidad' => 4, 'piso' => 1]);

    $this->datosMesa = fn (array $cambios = []) => $cambios + [
        'zona_id' => $this->zona->id,
        'numero' => 77,
        'piso' => 2,
        'capacidad' => 6,
        'pos_x' => '12.5',
        'pos_z' => '4.25',
        'forma' => 'rectangular',
        'activa' => '1',
    ];

    $this->datosTurno = fn (array $cambios = []) => $cambios + [
        'nombre' => 'Cena temprana',
        'hora_inicio' => '18:00',
        'hora_fin' => '19:30',
        'activo' => '1',
    ];

    // Una reserva viva (activa = 1) de la mesa y el turno de la prueba, en la fecha dada.
    $this->reservar = fn (string $fecha = '2027-01-12', array $extra = []) => Reserva::factory()->create($extra + [
        'mesa_id' => $this->mesa->id,
        'turno_id' => $this->turno->id,
        'fecha_reserva' => $fecha,
        'personas' => 4,
    ]);

    // Los siete días en el formato del formulario: abierto[dia] = 1 para los abiertos.
    $this->diasAbiertos = fn (array $cerrados = []) => ['abierto' => collect(range(0, 6))
        ->reject(fn ($dia) => in_array($dia, $cerrados, true))
        ->mapWithKeys(fn ($dia) => [$dia => '1'])
        ->all()];
});

// ---------------------------------------------------------------- Mesas

it('creates a table with zone, floor, shape, capacity and position', function () {
    $this->actingAs($this->admin)
        ->post(route('admin.local.mesas.store'), ($this->datosMesa)())
        ->assertRedirect(route('admin.local.mesas.index'))
        ->assertSessionHas('status');

    $mesa = Mesa::where('numero', 77)->firstOrFail();

    expect($mesa->zona_id)->toBe($this->zona->id)
        ->and($mesa->piso)->toBe(2)
        ->and($mesa->capacidad)->toBe(6)
        ->and($mesa->forma)->toBe('rectangular')
        ->and($mesa->pos_x)->toBe(12.5)
        ->and($mesa->pos_z)->toBe(4.25)
        ->and($mesa->activa)->toBeTrue()
        ->and($mesa->capacidadMinima())->toBe(5);
});

it('rejects capacity above 8 and a floor other than 1 or 2', function () {
    $this->actingAs($this->admin);

    $this->post(route('admin.local.mesas.store'), ($this->datosMesa)(['capacidad' => 9]))->assertSessionHasErrors('capacidad');
    $this->post(route('admin.local.mesas.store'), ($this->datosMesa)(['capacidad' => 0]))->assertSessionHasErrors('capacidad');
    $this->post(route('admin.local.mesas.store'), ($this->datosMesa)(['piso' => 3]))->assertSessionHasErrors('piso');
    $this->post(route('admin.local.mesas.store'), ($this->datosMesa)(['piso' => 0]))->assertSessionHasErrors('piso');

    expect(Mesa::where('numero', 77)->exists())->toBeFalse();
});

it('rejects invalid table data', function () {
    $this->actingAs($this->admin);

    $this->post(route('admin.local.mesas.store'), [])->assertSessionHasErrors(['zona_id', 'numero', 'piso', 'capacidad', 'pos_x', 'pos_z', 'forma']);
    $this->post(route('admin.local.mesas.store'), ($this->datosMesa)(['forma' => 'ovalada']))->assertSessionHasErrors('forma');
    $this->post(route('admin.local.mesas.store'), ($this->datosMesa)(['zona_id' => 999999]))->assertSessionHasErrors('zona_id');
    $this->post(route('admin.local.mesas.store'), ($this->datosMesa)(['numero' => $this->mesa->numero]))->assertSessionHasErrors('numero');
    $this->post(route('admin.local.mesas.store'), ($this->datosMesa)(['pos_x' => '-1']))->assertSessionHasErrors('pos_x');
    $this->post(route('admin.local.mesas.store'), ($this->datosMesa)(['pos_z' => '500']))->assertSessionHasErrors('pos_z');
    $this->post(route('admin.local.mesas.store'), ($this->datosMesa)(['pos_x' => 'lejos']))->assertSessionHasErrors('pos_x');
});

it('keeps every table inside the hall measured in config/salon.php', function () {
    $this->actingAs($this->admin);

    // El límite es el tamaño del salón de la configuración: justo en el borde se acepta; un centímetro más allá, no.
    $ancho = config('salon.ancho');
    $fondo = config('salon.fondo');

    $this->post(route('admin.local.mesas.store'), ($this->datosMesa)(['piso' => 1, 'pos_x' => (string) $ancho, 'pos_z' => (string) $fondo]))->assertSessionDoesntHaveErrors();
    $this->post(route('admin.local.mesas.store'), ($this->datosMesa)(['numero' => 901, 'piso' => 1, 'pos_x' => (string) ($ancho + 0.01)]))->assertSessionHasErrors('pos_x');
    $this->post(route('admin.local.mesas.store'), ($this->datosMesa)(['numero' => 902, 'piso' => 1, 'pos_z' => (string) ($fondo + 0.01)]))->assertSessionHasErrors('pos_z');

    // El formulario le pone al navegador el mismo tope.
    $this->get(route('admin.local.mesas.create'))->assertSee('max="'.$ancho.'"', false)->assertSee('max="'.$fondo.'"', false);

    // Si el administrador agranda el salón en la configuración, el límite se mueve con él.
    config(['salon.ancho' => 40]);
    $this->post(route('admin.local.mesas.store'), ($this->datosMesa)(['numero' => 903, 'piso' => 1, 'pos_x' => '39']))->assertSessionDoesntHaveErrors();
});

it('keeps a second floor table on the slab, not over the open hall or the staircase', function () {
    $this->actingAs($this->admin);

    // Sobre la losa: se acepta. Sobre el hueco abierto del salón principal (z mayor que 12.4 y x lejos de los bordes):
    // en el 3D quedaría flotando en el aire. Dentro de la escalera (x 24 a 25.8, z 10.5 a 16.5): tampoco.
    $this->post(route('admin.local.mesas.store'), ($this->datosMesa)(['numero' => 910, 'pos_x' => '12', 'pos_z' => '6']))->assertSessionDoesntHaveErrors();
    $this->post(route('admin.local.mesas.store'), ($this->datosMesa)(['numero' => 911, 'pos_x' => '10', 'pos_z' => '15']))->assertSessionHasErrors('pos_z');
    $this->post(route('admin.local.mesas.store'), ($this->datosMesa)(['numero' => 912, 'pos_x' => '24.5', 'pos_z' => '11']))->assertSessionHasErrors('pos_z');

    // La misma posición en el piso 1 es el salón principal: se acepta.
    $this->post(route('admin.local.mesas.store'), ($this->datosMesa)(['numero' => 913, 'piso' => 1, 'pos_x' => '10', 'pos_z' => '15']))->assertSessionDoesntHaveErrors();

    // Al editar, la misma regla.
    $this->put(route('admin.local.mesas.update', $this->mesa), ($this->datosMesa)(['numero' => $this->mesa->numero, 'pos_x' => '10', 'pos_z' => '15']))->assertSessionHasErrors('pos_z');
});

it('accepts every second floor table of the real plan on the slab', function () {
    $this->actingAs($this->admin);

    // Las mesas del piso 2 del plano de R4.
    foreach ([[3.0, 2.5], [7.5, 2.5], [12.0, 2.5], [22.0, 4.6], [3.0, 6.6], [7.5, 6.6], [12.0, 6.6], [15.8, 4.6]] as $i => [$x, $z]) {
        $this->post(route('admin.local.mesas.store'), ($this->datosMesa)(['numero' => 920 + $i, 'pos_x' => (string) $x, 'pos_z' => (string) $z]))->assertSessionDoesntHaveErrors();
    }
});

it('edits a table, moves it and changes its capacity', function () {
    $this->actingAs($this->admin)
        ->put(route('admin.local.mesas.update', $this->mesa), ($this->datosMesa)(['numero' => $this->mesa->numero, 'capacidad' => 8, 'pos_x' => '20']))
        ->assertRedirect(route('admin.local.mesas.index'));

    $mesa = $this->mesa->fresh();

    expect($mesa->capacidad)->toBe(8)->and($mesa->pos_x)->toBe(20.0)->and($mesa->piso)->toBe(2);
});

it('can keep the number of the table it is editing', function () {
    $this->actingAs($this->admin)
        ->put(route('admin.local.mesas.update', $this->mesa), ($this->datosMesa)(['numero' => $this->mesa->numero]))
        ->assertSessionDoesntHaveErrors();
});

it('refuses to deactivate a table with pending reservations, and allows it after they are cancelled or past', function () {
    ($this->reservar)('2027-01-12');
    $this->actingAs($this->admin);

    $this->put(route('admin.local.mesas.update', $this->mesa), ($this->datosMesa)(['numero' => $this->mesa->numero, 'activa' => '0']))
        ->assertSessionHasErrors('activa');
    expect(session('errors')->first('activa'))->toContain('1 reserva pendiente');

    expect($this->mesa->fresh()->activa)->toBeTrue();

    Reserva::query()->update(['activa' => null]);   // canceladas

    $this->put(route('admin.local.mesas.update', $this->mesa), ($this->datosMesa)(['numero' => $this->mesa->numero, 'activa' => '0']))
        ->assertSessionDoesntHaveErrors();

    expect($this->mesa->fresh()->activa)->toBeFalse();
});

it('counts a seated reservation of today as pending and tells to wait for the service to end', function () {
    ($this->reservar)('2027-01-10', ['estado_id' => App\Models\EstadoReserva::where('codigo', 'sentada')->value('id')]);

    $this->actingAs($this->admin)
        ->put(route('admin.local.mesas.update', $this->mesa), ($this->datosMesa)(['numero' => $this->mesa->numero, 'activa' => '0']))
        ->assertSessionHasErrors('activa');

    expect(session('errors')->first('activa'))->toContain('sentada')->toContain('espera a que termine el servicio');
});

it('does not count a completed reservation as pending, so a closed table can be changed', function () {
    // Una reserva ya pagada y completada de hoy sigue con activa = 1 hasta la medianoche, pero ya no hay nadie que sentar.
    Reserva::factory()->completada()->create([
        'mesa_id' => $this->mesa->id, 'turno_id' => $this->turno->id, 'fecha_reserva' => '2027-01-10', 'personas' => 4,
    ]);
    $this->actingAs($this->admin);

    $this->put(route('admin.local.mesas.update', $this->mesa), ($this->datosMesa)(['numero' => $this->mesa->numero, 'activa' => '0']))->assertSessionDoesntHaveErrors();
    $this->put(route('admin.local.turnos.update', $this->turno), ($this->datosTurno)(['hora_inicio' => '19:00', 'hora_fin' => '20:30', 'activo' => '0']))->assertSessionDoesntHaveErrors();
    $this->put(route('admin.local.dias.update'), ($this->diasAbiertos)([0]))->assertSessionDoesntHaveErrors();   // el domingo 10 de enero

    expect($this->mesa->fresh()->activa)->toBeFalse();
});

it('does not count past reservations as pending', function () {
    ($this->reservar)('2027-01-05');

    $this->actingAs($this->admin)
        ->put(route('admin.local.mesas.update', $this->mesa), ($this->datosMesa)(['numero' => $this->mesa->numero, 'activa' => '0']))
        ->assertSessionDoesntHaveErrors();
});

it('counts a reservation of today as pending', function () {
    ($this->reservar)('2027-01-10');   // hoy: podría estar sentada en este momento

    $this->actingAs($this->admin)
        ->put(route('admin.local.mesas.update', $this->mesa), ($this->datosMesa)(['numero' => $this->mesa->numero, 'activa' => '0']))
        ->assertSessionHasErrors('activa');
});

it('refuses a capacity change that leaves a pending reservation out of the table range', function () {
    ($this->reservar)('2027-01-12', ['personas' => 4]);
    $this->actingAs($this->admin);

    // De 4 a 2 personas de capacidad: la reserva de 4 ya no cabe.
    $this->put(route('admin.local.mesas.update', $this->mesa), ($this->datosMesa)(['numero' => $this->mesa->numero, 'capacidad' => 2]))
        ->assertSessionHasErrors('capacidad');

    // De 4 a 6: el rango pasa a 5-6 y la reserva de 4 tampoco encaja.
    $this->put(route('admin.local.mesas.update', $this->mesa), ($this->datosMesa)(['numero' => $this->mesa->numero, 'capacidad' => 6]))
        ->assertSessionHasErrors('capacidad');

    expect($this->mesa->fresh()->capacidad)->toBe(4);

    // De 4 a 5: el rango pasa a 4-5 y la reserva de 4 sigue encajando.
    $this->put(route('admin.local.mesas.update', $this->mesa), ($this->datosMesa)(['numero' => $this->mesa->numero, 'capacidad' => 5]))
        ->assertSessionDoesntHaveErrors();

    expect($this->mesa->fresh()->capacidad)->toBe(5);
});

it('deletes a table that never had reservations and refuses to delete one that did', function () {
    $sinReservas = Mesa::factory()->create();
    $this->actingAs($this->admin);

    $this->delete(route('admin.local.mesas.destroy', $sinReservas))->assertRedirect(route('admin.local.mesas.index'))->assertSessionHas('status');
    expect(Mesa::find($sinReservas->id))->toBeNull();

    ($this->reservar)('2027-01-05', ['activa' => null]);   // una reserva cancelada también cuenta: la clave foránea la protege

    $this->delete(route('admin.local.mesas.destroy', $this->mesa))->assertRedirect(route('admin.local.mesas.index'))->assertSessionHas('error');
    expect(Mesa::find($this->mesa->id))->not->toBeNull();
});

it('lists the tables grouped by floor with the range of people each one admits', function () {
    Mesa::factory()->create(['numero' => 201, 'piso' => 2, 'capacidad' => 8, 'forma' => 'rectangular']);

    $this->actingAs($this->admin)->get(route('admin.local.mesas.index'))
        ->assertOk()
        ->assertSeeInOrder(['Piso 1', 'Mesa '.$this->mesa->numero, 'Piso 2', 'Mesa 201', 'de 7 a 8 personas']);
});

it('shows the forms to create and edit a table', function () {
    $this->actingAs($this->admin)->get(route('admin.local.mesas.create'))->assertOk()->assertSee('Salón privado')->assertSee('rectangular');
    $this->actingAs($this->admin)->get(route('admin.local.mesas.edit', $this->mesa))->assertOk()->assertSee((string) $this->mesa->numero);
});

// ---------------------------------------------------------------- Turnos

it('creates and edits a shift', function () {
    $this->actingAs($this->admin)->post(route('admin.local.turnos.store'), ($this->datosTurno)())->assertRedirect(route('admin.local.turnos.index'));

    $nuevo = Turno::where('nombre', 'Cena temprana')->firstOrFail();
    expect(substr($nuevo->hora_inicio, 0, 5))->toBe('18:00')->and(substr($nuevo->hora_fin, 0, 5))->toBe('19:30')->and($nuevo->activo)->toBeTrue();

    $this->put(route('admin.local.turnos.update', $nuevo), ($this->datosTurno)(['nombre' => 'Cena temprana (renombrada)', 'hora_fin' => '19:45']))
        ->assertRedirect(route('admin.local.turnos.index'));

    expect($nuevo->fresh()->nombre)->toBe('Cena temprana (renombrada)')->and(substr($nuevo->fresh()->hora_fin, 0, 5))->toBe('19:45');
});

it('rejects a shift that ends before it starts or crosses midnight', function () {
    $this->actingAs($this->admin);

    $this->post(route('admin.local.turnos.store'), ($this->datosTurno)(['hora_inicio' => '19:00', 'hora_fin' => '19:00']))->assertSessionHasErrors('hora_fin');
    $this->post(route('admin.local.turnos.store'), ($this->datosTurno)(['hora_inicio' => '19:00', 'hora_fin' => '18:00']))->assertSessionHasErrors('hora_fin');
    $this->post(route('admin.local.turnos.store'), ($this->datosTurno)(['hora_inicio' => '23:00', 'hora_fin' => '00:30']))->assertSessionHasErrors('hora_fin');
    $this->post(route('admin.local.turnos.store'), ($this->datosTurno)(['hora_inicio' => '7pm']))->assertSessionHasErrors('hora_inicio');
    $this->post(route('admin.local.turnos.store'), [])->assertSessionHasErrors(['nombre', 'hora_inicio', 'hora_fin']);
});

it('has a database check so that a shift cannot end before it starts', function () {
    expect(fn () => DB::table('turnos')->insert(['nombre' => 'Mal', 'hora_inicio' => '20:00:00', 'hora_fin' => '19:00:00', 'activo' => true]))
        ->toThrow(QueryException::class);
});

it('refuses to deactivate a shift or move its start while it has pending reservations', function () {
    ($this->reservar)('2027-01-12');
    $this->actingAs($this->admin);

    $this->put(route('admin.local.turnos.update', $this->turno), ($this->datosTurno)(['hora_inicio' => '19:00', 'hora_fin' => '20:30', 'activo' => '0']))
        ->assertSessionHasErrors('activo');

    $this->put(route('admin.local.turnos.update', $this->turno), ($this->datosTurno)(['hora_inicio' => '19:15', 'hora_fin' => '20:30']))
        ->assertSessionHasErrors('hora_inicio');

    expect($this->turno->fresh()->activo)->toBeTrue()->and(substr($this->turno->fresh()->hora_inicio, 0, 5))->toBe('19:00');

    // El nombre y la hora de fin sí se pueden cambiar: ninguna reserva depende de ellos.
    $this->put(route('admin.local.turnos.update', $this->turno), ($this->datosTurno)(['nombre' => 'Cena', 'hora_inicio' => '19:00', 'hora_fin' => '20:45']))
        ->assertSessionDoesntHaveErrors();

    expect($this->turno->fresh()->nombre)->toBe('Cena');
});

it('allows to deactivate a shift once its reservations are cancelled', function () {
    ($this->reservar)('2027-01-12', ['activa' => null]);

    $this->actingAs($this->admin)
        ->put(route('admin.local.turnos.update', $this->turno), ($this->datosTurno)(['hora_inicio' => '19:00', 'hora_fin' => '20:30', 'activo' => '0']))
        ->assertSessionDoesntHaveErrors();

    expect($this->turno->fresh()->activo)->toBeFalse();
});

it('deletes a shift that never had reservations and refuses to delete one that did', function () {
    $sinReservas = Turno::factory()->create();
    $this->actingAs($this->admin);

    $this->delete(route('admin.local.turnos.destroy', $sinReservas))->assertRedirect(route('admin.local.turnos.index'))->assertSessionHas('status');
    expect(Turno::find($sinReservas->id))->toBeNull();

    ($this->reservar)('2027-01-05');

    $this->delete(route('admin.local.turnos.destroy', $this->turno))->assertSessionHas('error');
    expect(Turno::find($this->turno->id))->not->toBeNull();
});

it('lists the shifts and shows their forms', function () {
    // Un turno con nombre y horas que ningún seeder usa: si la lista no lo muestra, la prueba falla.
    $propio = Turno::factory()->create(['nombre' => 'Turno de prueba', 'hora_inicio' => '17:10:00', 'hora_fin' => '18:40:00']);

    $this->actingAs($this->admin)->get(route('admin.local.turnos.index'))->assertOk()->assertSee('Turno de prueba')->assertSee('17:10 a 18:40');
    $this->actingAs($this->admin)->get(route('admin.local.turnos.edit', $propio))->assertOk()->assertSee('value="17:10"', false);
    $this->actingAs($this->admin)->get(route('admin.local.turnos.edit', $this->turno))->assertOk()->assertSee('19:00');
    $this->actingAs($this->admin)->get(route('admin.local.turnos.create'))->assertOk();
});

// ---------------------------------------------------------------- Días de atención

it('edits the business days', function () {
    $this->actingAs($this->admin)->get(route('admin.local.dias.edit'))->assertOk()->assertSeeInOrder(['Lunes', 'Martes', 'Domingo']);

    $this->put(route('admin.local.dias.update'), ($this->diasAbiertos)([1]))   // cierra los lunes
        ->assertRedirect(route('admin.local.dias.edit'))
        ->assertSessionHas('status');

    expect(DiaAtencion::where('dia_semana', 1)->value('abierto'))->toBeFalse()
        ->and(DiaAtencion::where('abierto', true)->count())->toBe(6);

    $this->put(route('admin.local.dias.update'), ($this->diasAbiertos)())->assertRedirect();   // los reabre todos

    expect(DiaAtencion::where('abierto', true)->count())->toBe(7);
});

it('refuses to close a day that has pending reservations on that weekday', function () {
    ($this->reservar)('2027-01-11');   // lunes 11 de enero de 2027
    $this->actingAs($this->admin);

    $this->put(route('admin.local.dias.update'), ($this->diasAbiertos)([1]))->assertSessionHasErrors('abierto');
    expect(DiaAtencion::where('dia_semana', 1)->value('abierto'))->toBeTrue();

    // Otro día de la semana sí se puede cerrar.
    $this->put(route('admin.local.dias.update'), ($this->diasAbiertos)([3]))->assertSessionDoesntHaveErrors();
    expect(DiaAtencion::where('dia_semana', 3)->value('abierto'))->toBeFalse();
});

it('makes a closed day stop accepting reservations', function () {
    $this->actingAs($this->admin)->put(route('admin.local.dias.update'), ($this->diasAbiertos)([1]))->assertSessionDoesntHaveErrors();

    expect(fn () => app(ReservationService::class)->book(
        User::factory()->cliente()->create(), $this->mesa, $this->turno, CarbonImmutable::parse('2027-01-11', 'America/Lima'), 4
    ))->toThrow(RestaurantClosed::class);
});

// ---------------------------------------------------------------- Permisos

it('forbids personal and cliente everywhere in the local setup', function () {
    foreach ([User::factory()->personal()->create(), User::factory()->cliente()->create()] as $usuario) {
        $this->actingAs($usuario);

        $this->get(route('admin.local.mesas.index'))->assertForbidden();
        $this->get(route('admin.local.mesas.create'))->assertForbidden();
        $this->post(route('admin.local.mesas.store'), ($this->datosMesa)())->assertForbidden();
        $this->put(route('admin.local.mesas.update', $this->mesa), ($this->datosMesa)())->assertForbidden();
        $this->delete(route('admin.local.mesas.destroy', $this->mesa))->assertForbidden();
        $this->get(route('admin.local.turnos.index'))->assertForbidden();
        $this->post(route('admin.local.turnos.store'), ($this->datosTurno)())->assertForbidden();
        $this->put(route('admin.local.turnos.update', $this->turno), ($this->datosTurno)())->assertForbidden();
        $this->delete(route('admin.local.turnos.destroy', $this->turno))->assertForbidden();
        $this->get(route('admin.local.dias.edit'))->assertForbidden();
        $this->put(route('admin.local.dias.update'), ($this->diasAbiertos)([1, 2, 3]))->assertForbidden();
    }

    expect(Mesa::where('numero', 77)->exists())->toBeFalse()
        ->and(DiaAtencion::where('abierto', true)->count())->toBe(7);
});

it('redirects guests to the login page', function () {
    $this->get(route('admin.local.mesas.index'))->assertRedirect(route('login'));
    $this->put(route('admin.local.dias.update'), ($this->diasAbiertos)([1]))->assertRedirect(route('login'));
});

it('sends /admin/local to the tables', function () {
    $this->actingAs($this->admin)->get('/admin/local')->assertRedirect(route('admin.local.mesas.index'));
});
