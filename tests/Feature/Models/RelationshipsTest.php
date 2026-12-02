<?php

use App\Models\Alergeno;
use App\Models\Categoria;
use App\Models\ItemPedido;
use App\Models\Mesa;
use App\Models\MetodoPago;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\Plato;
use App\Models\Reserva;
use App\Models\Rol;
use App\Models\Turno;
use App\Models\User;
use App\Models\Zona;

beforeEach(function () {
    $this->seed();
});

it('links a reservation to its table, shift and orders', function () {
    $reserva = Reserva::factory()->create();
    $pedido = Pedido::factory()->create(['reserva_id' => $reserva->id]);

    expect($reserva->mesa)->toBeInstanceOf(Mesa::class)
        ->and($reserva->turno)->toBeInstanceOf(Turno::class)
        ->and($reserva->user)->toBeInstanceOf(User::class)
        ->and($reserva->pedidos)->toHaveCount(1)
        ->and($reserva->pedidos->first()->is($pedido))->toBeTrue()
        ->and($pedido->reserva->is($reserva))->toBeTrue();
});

it('lists the allergens of a menu item', function () {
    $plato = Plato::factory()->create();
    $gluten = Alergeno::where('nombre', 'gluten')->first();
    $mani = Alergeno::where('nombre', 'maní')->first();

    $plato->alergenos()->attach([$gluten->id, $mani->id]);

    expect($plato->alergenos->pluck('nombre')->sort()->values()->all())->toBe(['gluten', 'maní'])
        ->and($gluten->platos->contains($plato))->toBeTrue();   // contiene a este plato (el menú de demostración también usa «gluten»)
});

it('gives a user a role and a list of reservations', function () {
    $rol = Rol::where('codigo', 'cliente')->first();
    $user = User::factory()->create(['rol_id' => $rol->id]);
    Reserva::factory()->count(2)->create(['user_id' => $user->id]);

    expect($user->rol->is($rol))->toBeTrue()
        ->and($user->reservas)->toHaveCount(2)
        ->and($rol->users->first()->is($user))->toBeTrue();
});

it('reads the status of a reservation through its code', function () {
    $reserva = Reserva::factory()->create();

    expect($reserva->estado->codigo)->toBe('confirmada');
});

it('belongs a table to a zone and lists its reservations', function () {
    $zona = Zona::where('nombre', 'Ventanal')->first();
    $mesa = Mesa::factory()->create(['zona_id' => $zona->id]);
    Reserva::factory()->create(['mesa_id' => $mesa->id]);

    expect($mesa->zona->is($zona))->toBeTrue()
        ->and($zona->mesas->first()->is($mesa))->toBeTrue()
        ->and($mesa->reservas)->toHaveCount(1);
});

it('lists the items of an order with their dish', function () {
    $pedido = Pedido::factory()->create();
    $plato = Plato::factory()->create(['precio' => 48.00]);
    ItemPedido::factory()->create(['pedido_id' => $pedido->id, 'plato_id' => $plato->id, 'cantidad' => 2]);

    $item = $pedido->items->first();

    expect($pedido->items)->toHaveCount(1)
        ->and($item->plato->is($plato))->toBeTrue()
        ->and($item->pedido->is($pedido))->toBeTrue()
        ->and($item->precio_unitario)->toBe('48.00');
});

it('keeps the dish reachable from an old order item after a soft delete', function () {
    $plato = Plato::factory()->create(['precio' => 30.00]);
    $item = ItemPedido::factory()->create(['plato_id' => $plato->id]);

    $plato->delete();

    expect(Plato::find($plato->id))->toBeNull()
        ->and($item->fresh()->plato)->not->toBeNull()
        ->and($item->fresh()->plato->nombre)->toBe($plato->nombre)
        ->and($item->fresh()->precio_unitario)->toBe('30.00');
});

it('groups dishes by category', function () {
    $categoria = Categoria::factory()->create();
    Plato::factory()->count(3)->create(['categoria_id' => $categoria->id]);

    expect($categoria->platos)->toHaveCount(3)
        ->and($categoria->platos->first()->categoria->is($categoria))->toBeTrue();
});

it('links a payment to its reservation and payment method', function () {
    $reserva = Reserva::factory()->create();
    $metodo = MetodoPago::where('codigo', 'tarjeta')->first();
    $pago = Pago::factory()->create(['reserva_id' => $reserva->id, 'metodo_pago_id' => $metodo->id, 'monto' => 125.50]);

    expect($pago->reserva->is($reserva))->toBeTrue()
        ->and($pago->metodoPago->is($metodo))->toBeTrue()
        ->and($reserva->pagos)->toHaveCount(1)
        ->and($pago->monto)->toBe('125.50');
});

it('builds reservations in each status with the right active flag', function () {
    $confirmada = Reserva::factory()->create();
    $sentada = Reserva::factory()->sentada()->create();
    $cancelada = Reserva::factory()->cancelada()->create();
    $noPresentado = Reserva::factory()->noPresentado()->create();

    expect($confirmada->activa)->toBe(1)
        ->and($sentada->estado->codigo)->toBe('sentada')
        ->and($sentada->hora_llegada)->not->toBeNull()
        ->and($sentada->activa)->toBe(1)
        ->and($cancelada->estado->codigo)->toBe('cancelada')
        ->and($cancelada->activa)->toBeNull()
        ->and($noPresentado->estado->codigo)->toBe('no_presentado')
        ->and($noPresentado->activa)->toBeNull();
});

it('uses the Spanish table names declared in each model', function () {
    expect((new Rol)->getTable())->toBe('roles')
        ->and((new Mesa)->getTable())->toBe('mesas')
        ->and((new Reserva)->getTable())->toBe('reservas')
        ->and((new Plato)->getTable())->toBe('platos')
        ->and((new ItemPedido)->getTable())->toBe('items_pedido')
        ->and((new MetodoPago)->getTable())->toBe('metodos_pago');
});
