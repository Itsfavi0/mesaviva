<?php

use App\Models\Mesa;
use App\Models\Reserva;
use App\Models\Turno;
use App\Models\User;
use Carbon\CarbonImmutable;

/*
 * El ensayo de la demostración, hecho prueba: el recorrido completo de un sistema solo de reservas.
 * Tres clientes reservan el mismo turno; una cancela, otra llega y se sienta, y a otra el personal la marca
 * como «no se presentó». Al final, el administrador lee la asistencia en el reporte.
 */
beforeEach(function () {
    $this->seed();
    config(['mesaviva.pedidos' => false]); // el modo normal del sistema

    $this->turno = Turno::factory()->create(['hora_inicio' => '19:00:00', 'hora_fin' => '20:30:00']);
    $this->mesas = Mesa::factory()->count(3)->create(['capacidad' => 2]);

    $this->personal = User::factory()->personal()->create();
    $this->administrador = User::factory()->administrador()->create();
    [$this->ana, $this->bruno, $this->carla] = User::factory()->cliente()->count(3)->create();

    $this->lima = fn (string $fecha) => CarbonImmutable::parse($fecha, 'America/Lima');
    $this->travelTo(($this->lima)('2027-01-10 12:00')); // domingo, mediodía
});

it('runs the whole reservation journey: book, cancel, arrive, finish, miss, and read the attendance', function () {
    // 1. Tres clientes reservan para mañana en tres mesas distintas.
    $reservas = [];
    foreach ([[$this->ana, 0], [$this->bruno, 1], [$this->carla, 2]] as [$cliente, $i]) {
        $reservas[$cliente->name] = $this->actingAs($cliente)->postJson('/reservas', [
            'mesa_id' => $this->mesas[$i]->id, 'turno_id' => $this->turno->id, 'fecha' => '2027-01-11', 'personas' => 2,
        ])->assertCreated()->json('id');
    }

    // 2. La cliente ve su reserva en «Mis reservas».
    $this->actingAs($this->ana)->get('/mis-reservas')->assertOk()->assertSee('Mesa '.$this->mesas[0]->numero);

    // 3. Carla cambia de planes y cancela (faltan más de 2 horas).
    $this->actingAs($this->carla)->deleteJson("/reservas/{$reservas[$this->carla->name]}")->assertSuccessful();

    // 4. Mañana, antes del turno: el personal ve las mesas apartadas y todavía no puede marcar «no se presentó».
    $this->travelTo(($this->lima)('2027-01-11 18:45'));
    $this->actingAs($this->personal)->get('/mesas?turno_id='.$this->turno->id)->assertOk()->assertSee('Reservada');
    $this->actingAs($this->personal)->patch("/reservas/{$reservas[$this->bruno->name]}/no-presentado")->assertSessionHas('error');

    // 5. Ana llega y la sientan; su panel dice en qué mesa está.
    $this->travelTo(($this->lima)('2027-01-11 19:05'));
    $this->actingAs($this->personal)->patch("/reservas/{$reservas[$this->ana->name]}/sentar")->assertSessionHas('status');
    $this->actingAs($this->ana)->get('/dashboard')->assertOk()->assertSee('Estás en la mesa '.$this->mesas[0]->numero);
    $this->actingAs($this->personal)->get('/mesas?turno_id='.$this->turno->id)->assertSee('Ocupada')->assertSee('Terminó');

    // 6. Bruno no llegó: con el turno empezado, el personal lo marca.
    $this->actingAs($this->personal)->patch("/reservas/{$reservas[$this->bruno->name]}/no-presentado")->assertSessionHas('status');

    // 7. Ana termina y se va.
    $this->travelTo(($this->lima)('2027-01-11 20:20'));
    $this->actingAs($this->personal)->patch("/reservas/{$reservas[$this->ana->name]}/terminar")->assertSessionHas('status');

    $estados = Reserva::with('estado')->get()->mapWithKeys(fn (Reserva $r) => [$r->user->name => $r->estado->codigo]);
    expect($estados[$this->ana->name])->toBe('completada')
        ->and($estados[$this->bruno->name])->toBe('no_presentado')
        ->and($estados[$this->carla->name])->toBe('cancelada');

    // 8. El administrador lee el reporte: 3 reservas, 1 llegó, 1 no se presentó, 1 canceló → asistencia del 50 %.
    $this->actingAs($this->administrador)->get('/reportes?desde=2027-01-11&hasta=2027-01-11')->assertOk()
        ->assertSee('Reporte de reservas')
        ->assertSee('50 %')
        ->assertDontSee('Vendido');
});

it('does not offer anything about orders anywhere in the journey', function () {
    $this->travelTo(($this->lima)('2027-01-11 19:05'));
    $reserva = Reserva::factory()->sentada()->create(['user_id' => $this->ana->id, 'mesa_id' => $this->mesas[0]->id, 'turno_id' => $this->turno->id]);

    foreach ([[$this->ana, '/dashboard'], [$this->personal, '/mesas'], [$this->administrador, '/dashboard'], [$this->ana, '/menu']] as [$usuario, $ruta]) {
        $this->actingAs($usuario)->get($ruta)->assertOk()
            ->assertDontSee('Pedir a la cocina')
            ->assertDontSee('Enviar a la cocina')
            ->assertDontSee('Cuenta')
            ->assertDontSee('ticket');
    }

    expect($reserva->fresh()->estado->codigo)->toBe('sentada');
});
