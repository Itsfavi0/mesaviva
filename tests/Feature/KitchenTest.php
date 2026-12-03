<?php

use App\Models\ItemPedido;
use App\Models\Mesa;
use App\Models\Pedido;
use App\Models\Plato;
use App\Models\Reserva;
use App\Models\User;
use App\Models\Zona;
use Carbon\CarbonImmutable;

// «Hoy» de estas pruebas: domingo 10 de enero de 2027, 20:00 (hora de Lima).
beforeEach(function () {
    $this->seed();

    $this->travelTo(CarbonImmutable::parse('2027-01-10 20:00', 'America/Lima'));

    $this->personal = User::factory()->personal()->create();
    $this->administrador = User::factory()->administrador()->create();
    $this->cliente = User::factory()->cliente()->create();

    $this->lomo = Plato::factory()->create(['nombre' => 'Lomo saltado']);
    $this->ceviche = Plato::factory()->create(['nombre' => 'Ceviche clásico']);

    // Una reserva de hoy (por defecto sentada) en una mesa con número, piso y zona conocidos.
    $this->reservaDeHoy = function (?string $estado = 'sentada', array $mesa = []) {
        $factory = Reserva::factory();
        $factory = $estado === null ? $factory : $factory->{$estado}();

        return $factory->create([
            'mesa_id' => Mesa::factory()->create($mesa + ['zona_id' => Zona::firstOrCreate(['nombre' => 'Ventanal'])->id])->id,
            'fecha_reserva' => '2027-01-10',
        ]);
    };

    // Un pedido con una línea. `$minutos` es hace cuántos minutos llegó.
    $this->pedido = function (Reserva $reserva, ?string $estado = null, int $minutos = 0, ?Plato $plato = null, ?string $notas = null) {
        $factory = Pedido::factory();
        $factory = $estado === null ? $factory : $factory->{$estado}();

        $pedido = $factory->create([
            'reserva_id' => $reserva->id,
            'created_at' => now()->subMinutes($minutos),
        ]);

        ItemPedido::factory()->create([
            'pedido_id' => $pedido->id,
            'plato_id' => ($plato ?? $this->lomo)->id,
            'cantidad' => 2,
            'notas' => $notas,
        ]);

        return $pedido;
    };
});

// ---------- Pantalla y lista ----------

it('shows the kitchen screen to personal and to the administrador', function () {
    foreach ([$this->personal, $this->administrador] as $quien) {
        $this->actingAs($quien)->get('/cocina')
            ->assertOk()
            ->assertSee('Cocina')
            ->assertSee('id="kitchen"', false);
    }
});

it('lists open orders in order of arrival', function () {
    $reserva = ($this->reservaDeHoy)();

    $ultimo = ($this->pedido)($reserva, null, 2);
    $primero = ($this->pedido)($reserva, 'enPreparacion', 30);
    $medio = ($this->pedido)($reserva, 'listo', 10);

    $this->actingAs($this->personal)->getJson('/cocina/pedidos')
        ->assertOk()
        ->assertJsonCount(3)
        ->assertJsonPath('0.id', $primero->id)
        ->assertJsonPath('1.id', $medio->id)
        ->assertJsonPath('2.id', $ultimo->id);
});

it('describes each order: table, floor, zone, dishes with notes, state and waiting time', function () {
    $reserva = ($this->reservaDeHoy)('sentada', ['numero' => 9, 'piso' => 2]);
    $pedido = ($this->pedido)($reserva, null, 12, $this->lomo, 'sin ají');

    $this->actingAs($this->personal)->getJson('/cocina/pedidos')
        ->assertOk()
        ->assertJsonPath('0.id', $pedido->id)
        ->assertJsonPath('0.mesa.numero', 9)
        ->assertJsonPath('0.mesa.piso', 2)
        ->assertJsonPath('0.mesa.zona', 'Ventanal')
        ->assertJsonPath('0.estado.codigo', 'recibido')
        ->assertJsonPath('0.siguiente.codigo', 'preparando')
        ->assertJsonPath('0.minutos', 12)
        ->assertJsonPath('0.espera_larga', false)
        ->assertJsonPath('0.hora', '19:48')
        ->assertJsonPath('0.items.0.nombre', 'Lomo saltado')
        ->assertJsonPath('0.items.0.cantidad', 2)
        ->assertJsonPath('0.items.0.notas', 'sin ají');
});

it('marks an order that has waited 15 minutes or more', function () {
    $reserva = ($this->reservaDeHoy)();
    ($this->pedido)($reserva, null, 14);
    ($this->pedido)($reserva, null, 15);

    // Por orden de llegada: primero el de hace 15 minutos.
    $this->actingAs($this->personal)->getJson('/cocina/pedidos')
        ->assertJsonPath('0.minutos', 15)
        ->assertJsonPath('0.espera_larga', true)
        ->assertJsonPath('1.minutos', 14)
        ->assertJsonPath('1.espera_larga', false);
});

it('leaves delivered orders out of the list', function () {
    $reserva = ($this->reservaDeHoy)();
    ($this->pedido)($reserva, 'entregado');
    $abierto = ($this->pedido)($reserva);

    $this->actingAs($this->personal)->getJson('/cocina/pedidos')
        ->assertJsonCount(1)
        ->assertJsonPath('0.id', $abierto->id);
});

it('leaves out orders of cancelled or no-show reservations and of other days', function () {
    ($this->pedido)(($this->reservaDeHoy)('cancelada'));
    ($this->pedido)(($this->reservaDeHoy)('noPresentado'));

    $ayer = Reserva::factory()->sentada()->create(['fecha_reserva' => '2027-01-09']);
    $manana = Reserva::factory()->create(['fecha_reserva' => '2027-01-11']);
    ($this->pedido)($ayer);
    ($this->pedido)($manana);

    $abierto = ($this->pedido)(($this->reservaDeHoy)('sentada'));
    // Una reserva confirmada de hoy a la que el personal ya le tomó un pedido sí cuenta.
    $confirmada = ($this->pedido)(($this->reservaDeHoy)(null));

    $this->actingAs($this->personal)->getJson('/cocina/pedidos')
        ->assertJsonCount(2)
        ->assertJsonPath('0.id', $abierto->id)
        ->assertJsonPath('1.id', $confirmada->id);
});

it('still shows the name of a dish that was removed from the menu', function () {
    $retirado = Plato::factory()->create(['nombre' => 'Pulpo al olivo']);
    ($this->pedido)(($this->reservaDeHoy)(), null, 0, $retirado);
    $retirado->delete();

    $this->actingAs($this->personal)->getJson('/cocina/pedidos')
        ->assertJsonPath('0.items.0.nombre', 'Pulpo al olivo');
});

it('embeds the current orders in the page so it does not start empty', function () {
    ($this->pedido)(($this->reservaDeHoy)('sentada', ['numero' => 9]), null, 0, $this->ceviche);

    // El JSON va dentro de un atributo HTML (con las tildes escapadas): se revisan los datos de la vista.
    $respuesta = $this->actingAs($this->personal)->get('/cocina')->assertOk();

    expect($respuesta->viewData('configuracion')['pedidos'])->toHaveCount(1)
        ->and($respuesta->viewData('configuracion')['pedidos'][0]['items'][0]['nombre'])->toBe('Ceviche clásico');
});

// ---------- Avanzar el estado ----------

it('moves an order to the next status', function () {
    $pedido = ($this->pedido)(($this->reservaDeHoy)());

    $this->actingAs($this->personal)
        ->patchJson("/pedidos/{$pedido->id}/estado", ['desde' => 'recibido'])
        ->assertOk()
        ->assertJsonPath('id', $pedido->id)
        ->assertJsonPath('estado.codigo', 'preparando');

    expect($pedido->fresh()->estado->codigo)->toBe('preparando');

    $this->actingAs($this->administrador)
        ->patchJson("/pedidos/{$pedido->id}/estado", ['desde' => 'preparando'])
        ->assertOk()
        ->assertJsonPath('estado.codigo', 'listo');
});

it('returns 422 on an invalid transition: advancing a delivered order', function () {
    $pedido = ($this->pedido)(($this->reservaDeHoy)(), 'entregado');

    $this->actingAs($this->personal)
        ->patchJson("/pedidos/{$pedido->id}/estado", ['desde' => 'entregado'])
        ->assertStatus(422)
        ->assertJsonPath('message', fn (string $m) => str_contains($m, 'entregado'));

    expect($pedido->fresh()->estado->codigo)->toBe('entregado');
});

it('returns 422 and does not skip a step when the screen had an old state', function () {
    $pedido = ($this->pedido)(($this->reservaDeHoy)());

    // Dos pantallas vieron «recibido». La primera lo avanza...
    $this->actingAs($this->personal)->patchJson("/pedidos/{$pedido->id}/estado", ['desde' => 'recibido'])->assertOk();

    // ...y la segunda, que sigue creyendo que está en «recibido», no debe empujarlo a «listo».
    $this->actingAs($this->personal)
        ->patchJson("/pedidos/{$pedido->id}/estado", ['desde' => 'recibido'])
        ->assertStatus(422)
        ->assertJsonPath('message', fn (string $m) => str_contains($m, 'ya cambió'));

    expect($pedido->fresh()->estado->codigo)->toBe('preparando');
});

it('requires a valid "desde" state', function () {
    $pedido = ($this->pedido)(($this->reservaDeHoy)());

    foreach ([[], ['desde' => ''], ['desde' => 'cancelado'], ['desde' => ['recibido']]] as $datos) {
        $this->actingAs($this->personal)
            ->patchJson("/pedidos/{$pedido->id}/estado", $datos)
            ->assertStatus(422)
            ->assertJsonValidationErrors('desde');
    }

    expect($pedido->fresh()->estado->codigo)->toBe('recibido');
});

it('returns 404 for an order that does not exist', function () {
    $this->actingAs($this->personal)->patchJson('/pedidos/999999/estado', ['desde' => 'recibido'])->assertNotFound();
});

// ---------- Permisos ----------

it('forbids a cliente on the three kitchen routes', function () {
    $pedido = ($this->pedido)(($this->reservaDeHoy)());

    $this->actingAs($this->cliente)->get('/cocina')->assertForbidden();
    $this->actingAs($this->cliente)->getJson('/cocina/pedidos')->assertForbidden();
    $this->actingAs($this->cliente)->patchJson("/pedidos/{$pedido->id}/estado", ['desde' => 'recibido'])->assertForbidden();

    expect($pedido->fresh()->estado->codigo)->toBe('recibido');
});

it('sends a visitor without a session to login', function () {
    $pedido = ($this->pedido)(($this->reservaDeHoy)());

    $this->get('/cocina')->assertRedirect(route('login'));
    $this->getJson('/cocina/pedidos')->assertUnauthorized();
    $this->patchJson("/pedidos/{$pedido->id}/estado", ['desde' => 'recibido'])->assertUnauthorized();
});

it('shows the Cocina link only to personal and administrador', function () {
    // /mis-reservas usa el menú de la aplicación (la carta pública tiene otro).
    $this->actingAs($this->personal)->get('/mis-reservas')->assertSee(route('cocina'), false);
    $this->actingAs($this->administrador)->get('/mis-reservas')->assertSee(route('cocina'), false);
    $this->actingAs($this->cliente)->get('/mis-reservas')->assertDontSee(route('cocina'), false);
});
