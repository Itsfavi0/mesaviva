<?php

use App\Models\Mesa;
use App\Models\Pedido;
use App\Models\Reserva;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\UsuariosDemoSeeder;
use Illuminate\Support\Facades\Hash;

// Cuentas de demostración para ver cada vista (administrador, personal y clientes en situaciones distintas).
// «Hoy» de estas pruebas: domingo 10 de enero de 2027, 12:00 (hora de Lima).
beforeEach(function () {
    $this->seed();
    $this->travelTo(CarbonImmutable::parse('2027-01-10 12:00', 'America/Lima'));

    foreach ([2, 4, 4, 6, 8, 4, 4, 2] as $i => $capacidad) {
        Mesa::factory()->create(['numero' => $i + 1, 'capacidad' => $capacidad]);
    }

    $this->demo = fn (string $nombre) => User::where('email', "{$nombre}@mesaviva.test")->firstOrFail();
    $this->sembrar = fn () => $this->seed(UsuariosDemoSeeder::class);
});

it('creates one account per role with the demo password and a verified email', function () {
    ($this->sembrar)();

    expect(($this->demo)('admin')->tieneRol('administrador'))->toBeTrue()
        ->and(($this->demo)('personal')->tieneRol('personal'))->toBeTrue();

    foreach (['ana', 'carla', 'bruno', 'luis'] as $cliente) {
        $usuario = ($this->demo)($cliente);

        expect($usuario->tieneRol('cliente'))->toBeTrue()
            ->and(Hash::check(UsuariosDemoSeeder::CLAVE, $usuario->password))->toBeTrue()
            ->and($usuario->email_verified_at)->not->toBeNull();
    }
});

it('can be run again without duplicating accounts or reservations', function () {
    ($this->sembrar)();
    $usuarios = User::count();
    $reservas = Reserva::count();
    $pedidos = Pedido::count();

    ($this->sembrar)();

    expect(User::count())->toBe($usuarios)
        ->and(Reserva::count())->toBe($reservas)
        ->and(Pedido::count())->toBe($pedidos);
});

it('gives Ana upcoming reservations and one finished visit', function () {
    ($this->sembrar)();
    $ana = ($this->demo)('ana');

    $proximas = $ana->reservas()->pendientes()->with('turno')->get()->sortBy('fecha_reserva')->values();

    expect($proximas)->toHaveCount(2)
        ->and($proximas[0]->fecha_reserva->toDateString())->toBe('2027-01-11') // mañana
        ->and($ana->reservas()->whereHas('estado', fn ($e) => $e->where('codigo', 'completada'))->count())->toBe(1);
});

it('seats Carla today with a delivered round and one being prepared in the kitchen', function () {
    ($this->sembrar)();
    $reserva = ($this->demo)('carla')->reservas()->with('estado')->firstOrFail();
    $rondas = Pedido::with('estado')->where('reserva_id', $reserva->id)->orderBy('id')->get();

    expect($reserva->estado->codigo)->toBe('sentada')
        ->and($reserva->fecha_reserva->toDateString())->toBe('2027-01-10')
        ->and($rondas->map(fn ($ronda) => $ronda->estado->codigo)->all())->toBe(['entregado', 'preparando']);
});

it('seats Carla without any round when orders are off', function () {
    config(['mesaviva.pedidos' => false]);

    ($this->sembrar)();
    $reserva = ($this->demo)('carla')->reservas()->with('estado')->firstOrFail();

    // Sin pedidos no hay cocina: Carla solo está sentada, y el personal puede pulsar «Terminó».
    expect($reserva->estado->codigo)->toBe('sentada')
        ->and(Pedido::count())->toBe(0);
});

it('gives Bruno a confirmed reservation for today and Luis none', function () {
    ($this->sembrar)();

    $bruno = ($this->demo)('bruno')->reservas()->with('estado')->firstOrFail();

    expect($bruno->estado->codigo)->toBe('confirmada')
        ->and($bruno->fecha_reserva->toDateString())->toBe('2027-01-10')
        ->and(($this->demo)('luis')->reservas()->count())->toBe(0);
});

it('refreshes the dates when it is run another day', function () {
    ($this->sembrar)();

    $this->travelTo(CarbonImmutable::parse('2027-01-14 12:00', 'America/Lima'));
    ($this->sembrar)();

    $carla = ($this->demo)('carla')->reservas()->firstOrFail();
    $proximaAna = ($this->demo)('ana')->reservas()->pendientes()->get()->sortBy('fecha_reserva')->first();

    expect($carla->fecha_reserva->toDateString())->toBe('2027-01-14')
        ->and($proximaAna->fecha_reserva->toDateString())->toBe('2027-01-15');
});

it('does not touch reservations that are not part of the demo', function () {
    $otro = User::factory()->cliente()->create();
    $real = Reserva::factory()->create(['user_id' => $otro->id, 'fecha_reserva' => '2027-01-11']);

    ($this->sembrar)();
    ($this->sembrar)();

    expect(Reserva::find($real->id))->not->toBeNull()
        ->and(Reserva::where('notas', '!=', 'DEMO')->orWhereNull('notas')->count())->toBe(1);
});

it('picks a table that nobody else has booked for that day and shift', function () {
    $otro = User::factory()->cliente()->create();
    $primeraDeDos = Mesa::where('numero', 1)->firstOrFail();
    $segundoTurno = App\Models\Turno::orderBy('hora_inicio')->skip(1)->firstOrFail();

    // La mesa de 2 que se elegiría para Ana mañana ya está tomada.
    Reserva::factory()->create(['user_id' => $otro->id, 'mesa_id' => $primeraDeDos->id, 'turno_id' => $segundoTurno->id, 'fecha_reserva' => '2027-01-11']);

    ($this->sembrar)();

    $reservaDeAna = ($this->demo)('ana')->reservas()->pendientes()->get()->sortBy('fecha_reserva')->first();

    expect($reservaDeAna->mesa_id)->not->toBe($primeraDeDos->id);
});

it('creates the accounts even when the hall has no tables yet', function () {
    Mesa::query()->delete();

    ($this->sembrar)();

    expect(User::where('email', 'like', '%@mesaviva.test')->count())->toBe(6)
        ->and(Reserva::count())->toBe(0);
});

it('refuses to create demo accounts in production', function () {
    app()->detectEnvironment(fn () => 'production');

    // Directo, sin `db:seed`: ese comando ya pregunta «¿seguro?» en producción, y aquí se prueba la barrera propia del seeder.
    (new UsuariosDemoSeeder)->run();

    expect(User::where('email', 'like', '%@mesaviva.test')->count())->toBe(0);
});

it('lets each demo account sign in and see its own home', function (string $cuenta, string $ruta, string $texto) {
    ($this->sembrar)();

    $this->post('/login', ['email' => "{$cuenta}@mesaviva.test", 'password' => UsuariosDemoSeeder::CLAVE])
        ->assertRedirect(route('dashboard'));

    $this->get($ruta)->assertOk()->assertSee($texto);
})->with([
    'administrador en el panel' => ['admin', '/dashboard', 'Administrar el local'],
    'personal en la cocina' => ['personal', '/cocina', 'Cocina'],
    'Ana con su boleto' => ['ana', '/dashboard', 'Tus próximas reservas'],
    'Carla sentada' => ['carla', '/dashboard', 'Estás en la mesa'],
    'Carla con el carrito' => ['carla', '/menu', 'Enviar a la cocina'],
    'Bruno esperando mesa' => ['bruno', '/menu', 'cuando te sienten'],
    'Luis sin reservas' => ['luis', '/dashboard', 'Todavía no tienes una reserva próxima'],
]);
