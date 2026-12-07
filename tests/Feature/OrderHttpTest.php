<?php

use App\Models\ItemPedido;
use App\Models\Pedido;
use App\Models\Plato;
use App\Models\Reserva;
use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;

beforeEach(function () {
    $this->seed();

    $this->cliente = User::factory()->cliente()->create();
    $this->otro = User::factory()->cliente()->create();
    $this->personal = User::factory()->personal()->create();
    $this->administrador = User::factory()->administrador()->create();

    // Una reserva ya sentada, de este cliente, y dos platos con precio conocido.
    $this->reserva = Reserva::factory()->sentada()->create(['user_id' => $this->cliente->id]);
    $this->lomo = Plato::factory()->create(['nombre' => 'Lomo saltado', 'precio' => 58.50]);
    $this->ceviche = Plato::factory()->create(['nombre' => 'Ceviche clásico', 'precio' => 42.00]);

    $this->url = fn (?Reserva $reserva = null) => '/reservas/'.($reserva ?? $this->reserva)->id.'/pedidos';
    $this->cuerpo = fn () => ['items' => [
        ['plato_id' => $this->lomo->id, 'cantidad' => 2, 'notas' => 'sin ají'],
        ['plato_id' => $this->ceviche->id, 'cantidad' => 1],
    ]];

    RateLimiter::clear('pedidos');
});

// ---------- Crear una ronda ----------

it('lets a seated client send a round and returns it with its total', function () {
    $this->actingAs($this->cliente)->postJson(($this->url)(), ($this->cuerpo)())
        ->assertCreated()
        ->assertJsonPath('estado.codigo', 'recibido')
        ->assertJsonPath('ronda', 1)
        ->assertJsonPath('items.0.plato', 'Lomo saltado')
        ->assertJsonPath('items.0.cantidad', 2)
        ->assertJsonPath('items.0.notas', 'sin ají')
        ->assertJsonPath('items.1.notas', null)
        ->assertJsonPath('total', 159); // 2 × 58,50 + 1 × 42,00

    expect(Pedido::where('reserva_id', $this->reserva->id)->count())->toBe(1)
        ->and(ItemPedido::count())->toBe(2)
        ->and((float) ItemPedido::where('plato_id', $this->lomo->id)->value('precio_unitario'))->toBe(58.5);
});

it('numbers each new round of the same reservation', function () {
    $this->actingAs($this->cliente)->postJson(($this->url)(), ($this->cuerpo)())->assertCreated()->assertJsonPath('ronda', 1);
    $this->actingAs($this->cliente)->postJson(($this->url)(), ($this->cuerpo)())->assertCreated()->assertJsonPath('ronda', 2);

    expect(Pedido::where('reserva_id', $this->reserva->id)->count())->toBe(2);
});

it('makes the round show up on the kitchen screen', function () {
    // La cocina solo muestra reservas de hoy.
    $this->reserva->update(['fecha_reserva' => now()->toDateString()]);

    $this->actingAs($this->cliente)->postJson(($this->url)(), ($this->cuerpo)())->assertCreated();

    $this->actingAs($this->personal)->getJson('/cocina/pedidos')
        ->assertOk()
        ->assertJsonCount(1)
        ->assertJsonPath('0.mesa.numero', $this->reserva->mesa->numero);
});

it('gives a 403 to a client whose reservation is not seated yet', function () {
    $confirmada = Reserva::factory()->create(['user_id' => $this->cliente->id, 'fecha_reserva' => now()->toDateString()]);

    $this->actingAs($this->cliente)->postJson(($this->url)($confirmada), ($this->cuerpo)())->assertForbidden();

    expect(Pedido::count())->toBe(0);
});

it('does not let a client order on the reservation of someone else', function () {
    $this->actingAs($this->otro)->postJson(($this->url)(), ($this->cuerpo)())->assertForbidden();

    expect(Pedido::count())->toBe(0);
});

it('lets personal and the administrator order for a confirmed reservation', function () {
    $confirmada = Reserva::factory()->create(['user_id' => $this->cliente->id, 'fecha_reserva' => now()->toDateString()]);

    $this->actingAs($this->personal)->postJson(($this->url)($confirmada), ($this->cuerpo)())->assertCreated();
    $this->actingAs($this->administrador)->postJson(($this->url)($confirmada), ($this->cuerpo)())->assertCreated();

    expect(Pedido::where('reserva_id', $confirmada->id)->count())->toBe(2);
});

it('asks visitors to sign in', function () {
    $this->postJson(($this->url)(), ($this->cuerpo)())->assertUnauthorized();
});

it('rejects orders for a reservation that is closed', function (string $estado) {
    $cerrada = Reserva::factory()->{$estado}()->create(['user_id' => $this->cliente->id]);

    $this->actingAs($this->personal)->postJson(($this->url)($cerrada), ($this->cuerpo)())
        ->assertUnprocessable()
        ->assertJsonStructure(['message']);

    expect(Pedido::count())->toBe(0);
})->with(['cancelada', 'completada', 'noPresentado']);

it('rejects a dish that is no longer available and creates nothing', function () {
    $this->ceviche->update(['disponible' => false]);

    $this->actingAs($this->cliente)->postJson(($this->url)(), ($this->cuerpo)())
        ->assertUnprocessable()
        ->assertJsonPath('message', 'El plato «Ceviche clásico» ya no está disponible.');

    expect(Pedido::count())->toBe(0)->and(ItemPedido::count())->toBe(0);
});

it('validates the shape of the order', function (array $cuerpo, string $campo) {
    $this->actingAs($this->cliente)->postJson(($this->url)(), $cuerpo)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($campo);

    expect(Pedido::count())->toBe(0);
})->with([
    'sin platos' => [['items' => []], 'items'],
    'sin la lista' => [[], 'items'],
    'lista que no es lista' => [['items' => 'lomo'], 'items'],
    'sin plato' => [['items' => [['cantidad' => 1]]], 'items.0.plato_id'],
    'cantidad cero' => [['items' => [['plato_id' => 1, 'cantidad' => 0]]], 'items.0.cantidad'],
    'cantidad de más' => [['items' => [['plato_id' => 1, 'cantidad' => 21]]], 'items.0.cantidad'],
    'cantidad con decimales' => [['items' => [['plato_id' => 1, 'cantidad' => 1.5]]], 'items.0.cantidad'],
    'nota larguísima' => [['items' => [['plato_id' => 1, 'cantidad' => 1, 'notas' => str_repeat('a', 256)]]], 'items.0.notas'],
]);

it('limits how many rounds a person can send in a minute', function () {
    foreach (range(1, 20) as $i) {
        $this->actingAs($this->cliente)->postJson(($this->url)(), ($this->cuerpo)())->assertCreated();
    }

    $this->actingAs($this->cliente)->postJson(($this->url)(), ($this->cuerpo)())->assertStatus(429);
});

// ---------- Ver las rondas de una reserva ----------

it('lists the rounds of a reservation in order, with their state', function () {
    Pedido::factory()->entregado()->create(['reserva_id' => $this->reserva->id])
        ->items()->create(['plato_id' => $this->lomo->id, 'cantidad' => 1, 'precio_unitario' => 58.5]);
    Pedido::factory()->enPreparacion()->create(['reserva_id' => $this->reserva->id])
        ->items()->create(['plato_id' => $this->ceviche->id, 'cantidad' => 2, 'precio_unitario' => 42, 'notas' => 'sin cebolla']);

    $this->actingAs($this->cliente)->getJson(($this->url)())
        ->assertOk()
        ->assertJsonCount(2)
        ->assertJsonPath('0.ronda', 1)
        ->assertJsonPath('0.estado.codigo', 'entregado')
        ->assertJsonPath('1.ronda', 2)
        ->assertJsonPath('1.estado.codigo', 'preparando')
        ->assertJsonPath('1.estado.etiqueta', 'En preparación')
        ->assertJsonPath('1.items.0.plato', 'Ceviche clásico')
        ->assertJsonPath('1.total', 84);
});

it('lets personal see the rounds of any reservation but not another client', function () {
    $this->actingAs($this->personal)->getJson(($this->url)())->assertOk();
    $this->actingAs($this->otro)->getJson(($this->url)())->assertForbidden();
});

it('asks visitors to sign in before listing rounds', function () {
    $this->getJson(($this->url)())->assertUnauthorized();
});

it('does not mix the rounds of different reservations', function () {
    $otra = Reserva::factory()->sentada()->create(['user_id' => $this->otro->id]);
    Pedido::factory()->create(['reserva_id' => $otra->id]);

    $this->actingAs($this->cliente)->getJson(($this->url)())->assertOk()->assertJsonCount(0);
});

it('gives a 403, not a 422, on the cancelled reservation of someone else', function () {
    $ajena = Reserva::factory()->cancelada()->create(['user_id' => $this->otro->id]);

    $this->actingAs($this->cliente)->postJson(($this->url)($ajena), ($this->cuerpo)())->assertForbidden();
});

it('lists rounds that contain a dish removed from the menu afterwards', function () {
    Pedido::factory()->create(['reserva_id' => $this->reserva->id])
        ->items()->create(['plato_id' => $this->lomo->id, 'cantidad' => 1, 'precio_unitario' => 58.5]);

    $this->lomo->delete(); // borrado lógico

    $this->actingAs($this->cliente)->getJson(($this->url)())
        ->assertOk()
        ->assertJsonPath('0.items.0.plato', 'Lomo saltado');
});

it('refuses an order for a reservation of another day', function () {
    $ayer = Reserva::factory()->sentada()->create(['user_id' => $this->cliente->id, 'fecha_reserva' => now()->subDay()->toDateString()]);

    $this->actingAs($this->cliente)->postJson(($this->url)($ayer), ($this->cuerpo)())->assertUnprocessable();

    expect(Pedido::count())->toBe(0);
});

it('rejects an order with more lines than the limit', function () {
    $items = array_fill(0, 31, ['plato_id' => $this->lomo->id, 'cantidad' => 1]);

    $this->actingAs($this->cliente)->postJson(($this->url)(), ['items' => $items])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('items');
});
