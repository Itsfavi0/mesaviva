<?php

use App\Models\Pedido;
use App\Models\Reserva;
use App\Models\User;
use App\Services\ReservationService;

/*
 * Pedidos, cocina, ticket y pago se pueden apagar con `config('mesaviva.pedidos')` (variable PEDIDOS_ACTIVOS):
 * el sistema queda solo de reservas y de «¿llegó?». En las pruebas la variable vale `true` (phpunit.xml), y
 * estas pruebas la apagan una a una.
 */

beforeEach(function () {
    $this->seed();
    config(['mesaviva.pedidos' => false]);
    // Hora fija dentro del turno de la fábrica (19:00 a 20:30): el panel solo dice «Estás en la mesa» mientras el turno no terminó.
    $this->travelTo(Carbon\CarbonImmutable::parse(now('America/Lima')->toDateString().' 19:45', 'America/Lima'));

    $this->cliente = User::factory()->cliente()->create(['name' => 'Ana Quispe']);
    $this->personal = User::factory()->personal()->create();
    $this->administrador = User::factory()->administrador()->create();
    $this->reserva = Reserva::factory()->sentada()->create(['user_id' => $this->cliente->id]);
});

// ---------- Las rutas de pedidos desaparecen ----------

it('answers 404 to the kitchen, the rounds and the bill when orders are off', function () {
    $pedido = Pedido::factory()->create(['reserva_id' => $this->reserva->id]);
    $id = $this->reserva->id;

    $this->actingAs($this->personal)->get('/cocina')->assertNotFound();
    $this->actingAs($this->personal)->getJson('/cocina/pedidos')->assertNotFound();
    $this->actingAs($this->personal)->patchJson("/pedidos/{$pedido->id}/estado", ['desde' => 'recibido'])->assertNotFound();
    $this->actingAs($this->cliente)->getJson("/reservas/{$id}/pedidos")->assertNotFound();
    $this->actingAs($this->cliente)->postJson("/reservas/{$id}/pedidos", ['items' => []])->assertNotFound();
    $this->actingAs($this->administrador)->get("/reservas/{$id}/ticket")->assertNotFound();
    $this->actingAs($this->administrador)->post("/reservas/{$id}/pago", ['metodo_pago_id' => 1, 'total_visto' => '0.00'])->assertNotFound();
});

it('keeps the reservation screens working when orders are off', function () {
    $this->actingAs($this->personal)->get('/mesas')->assertOk();
    $this->actingAs($this->cliente)->get('/reservar')->assertOk();
    $this->actingAs($this->cliente)->get('/mis-reservas')->assertOk();
    $this->get('/menu')->assertOk();
});

// ---------- Y con ellas, sus botones y textos ----------

it('does not offer orders, the kitchen or the bill in the menus and the dashboards', function () {
    $this->actingAs($this->personal)->get('/dashboard')->assertOk()
        ->assertSee('Mesas de hoy')
        ->assertDontSee('Pedidos en cocina')
        ->assertDontSee('href="'.route('cocina').'"', false);

    $this->actingAs($this->cliente)->get('/dashboard')->assertOk()
        ->assertSee('Estás en la mesa')
        ->assertDontSee('Pedir a la cocina')
        ->assertDontSee('llega a la cocina');
});

it('shows the menu as a plain menu, without the cart', function (string $quien) {
    $this->actingAs($this->{$quien})->get('/menu')->assertOk()
        ->assertDontSee('data-carrito', false)
        ->assertDontSee('Enviar a la cocina')
        ->assertDontSee('Podrás pedir desde aquí');
})->with(['cliente', 'personal', 'administrador']);

it('does not promise rounds or a ticket on the home page', function () {
    $this->get('/')->assertOk()
        ->assertDontSee('Pides por rondas')
        ->assertDontSee('Tu ticket')
        ->assertSee('Llegas');
});

it('does not show the bill buttons on today\'s tables, and offers to finish the visit', function () {
    $this->actingAs($this->administrador)->get('/mesas?turno_id='.$this->reserva->turno_id)->assertOk()
        ->assertDontSee("/reservas/{$this->reserva->id}/ticket", false)
        ->assertSee("/reservas/{$this->reserva->id}/terminar", false)
        ->assertSee('Terminó');
});

// ---------- Cerrar la visita sin cobrar ----------

it('lets the staff finish a seated visit, which leaves the reservation completed', function () {
    $this->actingAs($this->personal)->patch("/reservas/{$this->reserva->id}/terminar")
        ->assertRedirect(route('mesas.index'))
        ->assertSessionHas('status');

    $reserva = $this->reserva->fresh();
    // Como al pagar: la mesa sigue ocupada hasta que termine el turno.
    expect($reserva->estado->codigo)->toBe('completada')->and($reserva->activa)->toBe(1);
});

it('only finishes a seated reservation', function (?string $estado) {
    $reserva = ($estado === null ? Reserva::factory() : Reserva::factory()->{$estado}())->create();
    $antes = $reserva->estado->codigo;

    $this->actingAs($this->personal)->patch("/reservas/{$reserva->id}/terminar")
        ->assertRedirect(route('mesas.index'))
        ->assertSessionHas('error');

    expect($reserva->fresh()->estado->codigo)->toBe($antes);
})->with(['confirmada' => [null], 'cancelada' => ['cancelada'], 'no se presentó' => ['noPresentado'], 'ya completada' => ['completada']]);

it('does not finish twice from an old copy of the reservation', function () {
    $copiaVieja = Reserva::find($this->reserva->id);
    app(ReservationService::class)->complete($this->reserva);

    expect(fn () => app(ReservationService::class)->complete($copiaVieja))->toThrow(DomainException::class);
});

it('does not let a client finish a visit', function () {
    $this->actingAs($this->cliente)->patch("/reservas/{$this->reserva->id}/terminar")->assertForbidden();

    expect($this->reserva->fresh()->estado->codigo)->toBe('sentada');
});

it('closes the visit with the bill, not with this button, when orders are on', function () {
    config(['mesaviva.pedidos' => true]);

    $this->actingAs($this->personal)->patch("/reservas/{$this->reserva->id}/terminar")->assertNotFound();

    expect($this->reserva->fresh()->estado->codigo)->toBe('sentada');
});

// ---------- El reporte habla de asistencia ----------

it('reports attendance instead of sales when orders are off', function () {
    $this->actingAs($this->administrador)->get('/reportes')->assertOk()
        ->assertSee('Reporte de reservas')
        ->assertSee('Asistencia')
        ->assertSee('No se presentaron')
        ->assertDontSee('Vendido')
        ->assertDontSee('Ventas por día')
        ->assertDontSee('Platos más vendidos');
});

it('still reports sales when orders are on', function () {
    config(['mesaviva.pedidos' => true]);

    $this->actingAs($this->administrador)->get('/reportes')->assertOk()
        ->assertSee('Reporte de ventas')
        ->assertSee('Vendido');
});
