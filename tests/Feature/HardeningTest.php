<?php

use App\Models\Mesa;
use App\Models\Pago;
use App\Models\Reserva;
use App\Models\Turno;
use App\Models\User;
use App\Services\LocalService;
use App\Services\ReservationService;
use App\Services\TicketService;
use Carbon\CarbonImmutable;
use Database\Seeders\UsuariosDemoSeeder;

// Arreglos de la revisión final del backend (Hito 8): seguridad, reglas que faltaban y detalles del cierre de visitas.
// «Hoy» de estas pruebas: domingo 10 de enero de 2027, 12:00 (hora de Lima).
beforeEach(function () {
    $this->seed();
    config(['mesaviva.pedidos' => false]);
    $this->travelTo(CarbonImmutable::parse('2027-01-10 12:00', 'America/Lima'));

    $this->turno = Turno::factory()->create(['hora_inicio' => '19:00:00', 'hora_fin' => '20:30:00']);
    $this->cliente = User::factory()->cliente()->create(['name' => 'Ana Quispe']);
    $this->personal = User::factory()->personal()->create();
    $this->administrador = User::factory()->administrador()->create();

    $this->reservaDe = fn (string $fecha, ?string $estado = null, ?User $user = null) => ($estado === null ? Reserva::factory() : Reserva::factory()->{$estado}())
        ->create(['user_id' => ($user ?? $this->cliente)->id, 'fecha_reserva' => $fecha]);
    $this->reservar = fn (string $fecha = '2027-01-11') => $this->actingAs($this->cliente)->postJson('/reservas', [
        'mesa_id' => Mesa::factory()->create(['capacidad' => 2])->id, 'turno_id' => $this->turno->id, 'fecha' => $fecha, 'personas' => 2,
    ]);
});

// ---------- Que nadie acapare todas las mesas ----------

it('does not let a client hold more than the allowed number of future reservations', function () {
    config(['mesaviva.max_reservas_activas' => 2]);
    ($this->reservaDe)('2027-01-11');
    ($this->reservaDe)('2027-01-12');

    ($this->reservar)('2027-01-13')
        ->assertUnprocessable()
        ->assertJsonPath('message', fn (string $mensaje) => str_contains($mensaje, '2 reservas'));

    expect(Reserva::where('user_id', $this->cliente->id)->count())->toBe(2);
});

it('lets the client book again after cancelling one', function () {
    config(['mesaviva.max_reservas_activas' => 2]);
    $primera = ($this->reservaDe)('2027-01-12');
    ($this->reservaDe)('2027-01-13');

    $this->actingAs($this->cliente)->deleteJson("/reservas/{$primera->id}")->assertSuccessful();

    ($this->reservar)('2027-01-14')->assertCreated();
});

it('only counts reservations that are still waiting: not past, cancelled, seated or no-show ones', function () {
    config(['mesaviva.max_reservas_activas' => 1]);
    ($this->reservaDe)('2027-01-05', 'completada');
    ($this->reservaDe)('2027-01-06', 'cancelada');
    ($this->reservaDe)('2027-01-07', 'noPresentado');
    ($this->reservaDe)('2027-01-10', 'sentada');

    ($this->reservar)('2027-01-11')->assertCreated();   // la primera que cuenta
    ($this->reservar)('2027-01-12')->assertUnprocessable(); // la segunda ya no
});

it('has a default limit of two pending reservations per client', function () {
    expect(config('mesaviva.max_reservas_activas'))->toBe(2);
});

it('stops Ana of the demo at the limit but lets Luis, who has none, book', function () {
    $this->seed(Database\Seeders\MesaSeeder::class);
    $this->seed(UsuariosDemoSeeder::class);

    foreach (['ana' => 422, 'luis' => 201] as $cuenta => $codigo) {
        $this->actingAs(User::where('email', "{$cuenta}@mesaviva.test")->firstOrFail())->postJson('/reservas', [
            'mesa_id' => Mesa::where('capacidad', 2)->firstOrFail()->id, 'turno_id' => $this->turno->id, 'fecha' => '2027-01-13', 'personas' => 2,
        ])->assertStatus($codigo);
    }
});

it('does not count another client\'s reservations', function () {
    config(['mesaviva.max_reservas_activas' => 1]);
    ($this->reservaDe)('2027-01-11', null, User::factory()->cliente()->create());

    ($this->reservar)('2027-01-12')->assertCreated();
});

// ---------- Sentar solo el día de la reserva ----------

it('seats only a reservation of today', function (string $fecha) {
    $reserva = ($this->reservaDe)($fecha);

    expect(fn () => app(ReservationService::class)->seat($reserva))->toThrow(DomainException::class, 'de hoy');
    expect($reserva->fresh()->estado->codigo)->toBe('confirmada');
})->with(['mañana' => '2027-01-11', 'ayer' => '2027-01-09', 'dentro de un mes' => '2027-02-05']);

it('still seats a reservation of today before its shift starts', function () {
    $reserva = ($this->reservaDe)('2027-01-10');

    expect(app(ReservationService::class)->seat($reserva)->estado->codigo)->toBe('sentada');
});

it('answers the staff with a notice when they try to seat a reservation of another day', function () {
    $reserva = ($this->reservaDe)('2027-01-11');

    $this->actingAs($this->personal)->patch("/reservas/{$reserva->id}/sentar")->assertSessionHas('error');

    expect($reserva->fresh()->estado->codigo)->toBe('confirmada');
});

// ---------- Registro y recuperación de contraseña ----------

it('limits how many accounts can be created from the same address in a minute', function () {
    foreach (range(1, 6) as $i) {
        $this->post('/register', [])->assertStatus(302);
    }

    $this->post('/register', [])->assertStatus(429);
});

it('limits password reset requests and answers the same way for any email', function () {
    $this->post('/forgot-password', ['email' => 'no-existe@mesaviva.test'])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status');

    $this->post('/forgot-password', ['email' => $this->cliente->email])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status');

    foreach (range(1, 4) as $i) {
        $this->post('/forgot-password', ['email' => "otro{$i}@mesaviva.test"]);
    }

    $this->post('/forgot-password', ['email' => 'x@mesaviva.test'])->assertStatus(429);
});

it('still validates that the email field of a password reset request is an email', function () {
    $this->post('/forgot-password', ['email' => 'no es un correo'])->assertSessionHasErrors('email');
});

it('sends basic security headers on every page', function () {
    $this->get('/')->assertOk()
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
});

// ---------- Terminar la visita: lo que queda abierto ----------

it('tells the administrator to press «Terminó» when a seated reservation blocks a change and orders are off', function () {
    $mesa = Mesa::factory()->create(['capacidad' => 4, 'piso' => 1]);
    Reserva::factory()->sentada()->create(['mesa_id' => $mesa->id, 'turno_id' => $this->turno->id, 'fecha_reserva' => '2027-01-10']);

    $cambios = [
        'zona_id' => $mesa->zona_id, 'numero' => $mesa->numero, 'piso' => 1, 'capacidad' => 4,
        'pos_x' => '5', 'pos_z' => '5', 'forma' => 'redonda', 'activa' => '0',
    ];

    $this->actingAs($this->administrador)->put(route('admin.local.mesas.update', $mesa), $cambios)->assertSessionHasErrors('activa');
    expect(session('errors')->first('activa'))->toContain('Terminó')->not->toContain('espera a que termine el servicio');

    // Con los pedidos prendidos sigue valiendo el aviso de siempre: la visita la cierra el cobro.
    config(['mesaviva.pedidos' => true]);
    $this->actingAs($this->administrador)->put(route('admin.local.mesas.update', $mesa), $cambios)->assertSessionHasErrors('activa');
    expect(session('errors')->first('activa'))->toContain('espera a que termine el servicio');
});

it('stops telling the client «Estás en la mesa» once the shift of a seated table is over and orders are off', function () {
    $reserva = ($this->reservaDe)('2027-01-10', 'sentada');
    $reserva->update(['turno_id' => $this->turno->id, 'user_id' => $this->cliente->id]);

    $this->travelTo(CarbonImmutable::parse('2027-01-10 19:45', 'America/Lima'));
    $this->actingAs($this->cliente)->get('/dashboard')->assertOk()->assertSee('Estás en la mesa');

    $this->travelTo(CarbonImmutable::parse('2027-01-10 21:15', 'America/Lima')); // el turno terminó a las 20:30
    $this->actingAs($this->cliente)->get('/dashboard')->assertOk()->assertDontSee('Estás en la mesa');
});

// ---------- Seeders ----------

it('does not seed the tables again when the local already has some, even if the administrator renumbered one', function () {
    $this->seed(Database\Seeders\MesaSeeder::class);
    Mesa::where('numero', 1)->update(['numero' => 25]);

    $this->seed(Database\Seeders\MesaSeeder::class);

    expect(Mesa::count())->toBe(19)->and(Mesa::where('numero', 1)->exists())->toBeFalse();
});

it('can rebuild the demo scenarios after the administrator charged a demo account', function () {
    config(['mesaviva.pedidos' => true]);
    $this->seed(Database\Seeders\MesaSeeder::class);
    $this->seed(UsuariosDemoSeeder::class);

    $carla = User::where('email', 'carla@mesaviva.test')->firstOrFail()->reservas()->firstOrFail();
    App\Models\Pedido::query()->update(['estado_id' => App\Models\EstadoPedido::where('codigo', 'entregado')->value('id')]); // todo entregado: ya se puede cobrar
    app(TicketService::class)->pay($carla, App\Models\MetodoPago::firstOrFail());
    expect(Pago::count())->toBe(1);

    $this->seed(UsuariosDemoSeeder::class);

    expect(Pago::count())->toBe(0)
        ->and(User::where('email', 'carla@mesaviva.test')->firstOrFail()->reservas()->count())->toBe(1);
});

it('skips a demo scenario instead of failing when the client already has a real reservation at that time', function () {
    $this->seed(Database\Seeders\MesaSeeder::class);
    $this->seed(UsuariosDemoSeeder::class);
    $ana = User::where('email', 'ana@mesaviva.test')->firstOrFail();
    $demo = $ana->reservas()->where('notas', 'DEMO')->where('fecha_reserva', '2027-01-11')->firstOrFail();

    // Una reserva real de Ana, sin la marca, en el mismo día y turno que su escenario de mañana.
    $demo->update(['notas' => null]);

    $this->seed(UsuariosDemoSeeder::class);

    expect($ana->reservas()->where('fecha_reserva', '2027-01-11')->where('turno_id', $demo->turno_id)->count())->toBe(1);
});
