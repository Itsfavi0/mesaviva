<?php

use App\Exceptions\Order\DishNotAvailable;
use App\Exceptions\Order\InvalidOrder;
use App\Exceptions\Order\InvalidOrderTransition;
use App\Exceptions\Order\ReservationClosed;
use App\Exceptions\Order\ReservationNotSeated;
use App\Models\ItemPedido;
use App\Models\Pedido;
use App\Models\Plato;
use App\Models\Reserva;
use App\Models\User;
use App\Services\OrderService;
use Illuminate\Auth\Access\AuthorizationException;

beforeEach(function () {
    $this->seed();

    $this->service = new OrderService;
    $this->cliente = User::factory()->cliente()->create();
    $this->personal = User::factory()->personal()->create();
    $this->administrador = User::factory()->administrador()->create();

    // Una reserva ya sentada, de este cliente.
    $this->reserva = Reserva::factory()->sentada()->create(['user_id' => $this->cliente->id]);

    $this->lomo = Plato::factory()->create(['nombre' => 'Lomo saltado', 'precio' => 58.50]);
    $this->ceviche = Plato::factory()->create(['nombre' => 'Ceviche clásico', 'precio' => 42.00]);

    $this->items = fn () => [
        ['plato_id' => $this->lomo->id, 'cantidad' => 2, 'notas' => 'sin ají'],
        ['plato_id' => $this->ceviche->id, 'cantidad' => 1, 'notas' => null],
    ];
});

it('places an order in recibido with its items, quantities and notes', function () {
    $pedido = $this->service->place($this->reserva, $this->cliente, ($this->items)());

    expect($pedido->exists)->toBeTrue()
        ->and($pedido->reserva_id)->toBe($this->reserva->id)
        ->and($pedido->estado->codigo)->toBe('recibido')
        ->and($pedido->items)->toHaveCount(2);

    $lomo = $pedido->items->firstWhere('plato_id', $this->lomo->id);

    expect($lomo->cantidad)->toBe(2)->and($lomo->notas)->toBe('sin ají');
    expect($pedido->items->firstWhere('plato_id', $this->ceviche->id)->notas)->toBeNull();
});

it('copies the current price into precio_unitario', function () {
    $pedido = $this->service->place($this->reserva, $this->cliente, ($this->items)());

    expect($pedido->items->firstWhere('plato_id', $this->lomo->id)->precio_unitario)->toBe('58.50')
        ->and($pedido->items->firstWhere('plato_id', $this->ceviche->id)->precio_unitario)->toBe('42.00');
});

it('keeps the old price on a placed order when the dish price changes later', function () {
    $primero = $this->service->place($this->reserva, $this->cliente, ($this->items)());

    $this->lomo->update(['precio' => 70.00]);
    $segundo = $this->service->place($this->reserva, $this->cliente, ($this->items)());

    // La primera ronda conserva el precio de cuando se pidió; la segunda usa el nuevo.
    expect(ItemPedido::where('pedido_id', $primero->id)->where('plato_id', $this->lomo->id)->value('precio_unitario'))->toBe('58.50')
        ->and(ItemPedido::where('pedido_id', $segundo->id)->where('plato_id', $this->lomo->id)->value('precio_unitario'))->toBe('70.00');
});

it('lets a cliente order only when seated', function () {
    $confirmada = Reserva::factory()->create(['user_id' => $this->cliente->id, 'fecha_reserva' => now()->toDateString()]);

    expect(fn () => $this->service->place($confirmada, $this->cliente, ($this->items)()))
        ->toThrow(ReservationNotSeated::class, 'sentados');

    expect(Pedido::count())->toBe(0);
});

it('does not let a cliente order on the reservation of somebody else', function () {
    $otro = User::factory()->cliente()->create();

    expect(fn () => $this->service->place($this->reserva, $otro, ($this->items)()))
        ->toThrow(AuthorizationException::class);

    expect(Pedido::count())->toBe(0);
});

it('lets personal and administrador order at any time while the reservation is open', function () {
    $confirmada = Reserva::factory()->create(['fecha_reserva' => now()->toDateString()]); // el cliente todavía no se sienta

    foreach ([$this->personal, $this->administrador] as $quien) {
        foreach ([$confirmada, $this->reserva] as $reserva) {
            $pedido = $this->service->place($reserva, $quien, ($this->items)());

            expect($pedido->exists)->toBeTrue()->and($pedido->estado->codigo)->toBe('recibido');
        }
    }

    expect(Pedido::count())->toBe(4);
});

it('refuses an order for a cancelled, no-show or completed reservation, even from personal', function () {
    $cerradas = [
        'cancelada' => Reserva::factory()->cancelada()->create(),
        'no se presentó' => Reserva::factory()->noPresentado()->create(),
        'completada' => Reserva::factory()->completada()->create(),
    ];

    foreach ($cerradas as $nombre => $reserva) {
        expect(fn () => $this->service->place($reserva, $this->personal, ($this->items)()))
            ->toThrow(ReservationClosed::class);

        // También el cliente dueño: una reserva cerrada no admite pedidos de nadie.
        expect(fn () => $this->service->place($reserva, $reserva->user, ($this->items)()))
            ->toThrow(ReservationClosed::class);
    }

    expect(Pedido::count())->toBe(0);
});

it('allows several rounds per reservation', function () {
    $this->service->place($this->reserva, $this->cliente, ($this->items)());
    $this->service->place($this->reserva, $this->cliente, [['plato_id' => $this->ceviche->id, 'cantidad' => 3]]);
    $this->service->place($this->reserva, $this->personal, [['plato_id' => $this->lomo->id, 'cantidad' => 1]]);

    expect($this->reserva->pedidos()->count())->toBe(3);
});

it('rejects an unavailable, deleted or unknown dish and creates nothing', function () {
    $apagado = Plato::factory()->noDisponible()->create();
    $retirado = Plato::factory()->create();
    $retirado->delete();

    foreach ([$apagado->id, $retirado->id, 999999] as $platoId) {
        expect(fn () => $this->service->place($this->reserva, $this->cliente, [['plato_id' => $platoId, 'cantidad' => 1]]))
            ->toThrow(DishNotAvailable::class);
    }

    expect(Pedido::count())->toBe(0);
});

it('is all or nothing: one bad dish in the list creates no order at all', function () {
    $apagado = Plato::factory()->noDisponible()->create();

    expect(fn () => $this->service->place($this->reserva, $this->cliente, [
        ['plato_id' => $this->lomo->id, 'cantidad' => 1],
        ['plato_id' => $apagado->id, 'cantidad' => 1],
    ]))->toThrow(DishNotAvailable::class);

    expect(Pedido::count())->toBe(0)->and(ItemPedido::count())->toBe(0);
});

it('rejects an empty order and quantities outside 1 to 20', function () {
    expect(fn () => $this->service->place($this->reserva, $this->cliente, []))->toThrow(InvalidOrder::class);

    foreach ([0, -1, 21] as $cantidad) {
        expect(fn () => $this->service->place($this->reserva, $this->cliente, [['plato_id' => $this->lomo->id, 'cantidad' => $cantidad]]))
            ->toThrow(InvalidOrder::class, '1 y 20');
    }

    // El borde se acepta.
    expect($this->service->place($this->reserva, $this->cliente, [['plato_id' => $this->lomo->id, 'cantidad' => 20]])->exists)->toBeTrue();
    expect(Pedido::count())->toBe(1);
});

it('rejects a note longer than the column allows instead of failing in the database', function () {
    expect(fn () => $this->service->place($this->reserva, $this->cliente, [
        ['plato_id' => $this->lomo->id, 'cantidad' => 1, 'notas' => str_repeat('a', 256)],
    ]))->toThrow(InvalidOrder::class, '255');

    expect(Pedido::count())->toBe(0);
});

it('advances only forward: recibido, preparando, listo, entregado', function () {
    $pedido = $this->service->place($this->reserva, $this->personal, ($this->items)());

    $recorrido = [$pedido->estado->codigo];

    foreach (range(1, 3) as $paso) {
        $pedido = $this->service->advance($pedido);
        $recorrido[] = $pedido->estado->codigo;
    }

    expect($recorrido)->toBe(['recibido', 'preparando', 'listo', 'entregado']);
});

it('rejects advancing a delivered order, so it never goes back to recibido', function () {
    $pedido = Pedido::factory()->entregado()->create(['reserva_id' => $this->reserva->id]);

    expect(fn () => $this->service->advance($pedido))->toThrow(InvalidOrderTransition::class, 'entregado');

    expect($pedido->fresh()->estado->codigo)->toBe('entregado');
});

it('does not skip a step when two screens press next on the same order (stale copy)', function () {
    $pedido = $this->service->place($this->reserva, $this->personal, ($this->items)());

    // Dos pantallas de cocina cargaron el pedido en «recibido»; la primera lo avanza...
    $copiaVieja = Pedido::find($pedido->id);
    $this->service->advance($pedido);

    // ...y la segunda, con su copia vieja, no debe empujarlo otro paso más.
    expect(fn () => $this->service->advance($copiaVieja))->toThrow(InvalidOrderTransition::class, 'ya cambió');

    expect($pedido->fresh()->estado->codigo)->toBe('preparando');
});

it('refuses an order for a reservation that is not for today', function (?string $estado, string $cuando) {
    // `null` = confirmada, el estado por defecto de la fábrica.
    $fabrica = $estado === null ? Reserva::factory() : Reserva::factory()->{$estado}();
    $reserva = $fabrica->create(['fecha_reserva' => now()->modify($cuando)->toDateString()]);

    expect(fn () => $this->service->place($reserva, $this->personal, ($this->items)()))->toThrow(ReservationClosed::class);
    expect(Pedido::count())->toBe(0);
})->with([
    'sentada de ayer' => ['sentada', 'yesterday'],
    'confirmada de mañana' => [null, 'tomorrow'],
]);

it('refuses more order lines than the limit', function () {
    $lineas = array_fill(0, OrderService::LINEAS_MAXIMAS + 1, ['plato_id' => $this->lomo->id, 'cantidad' => 1]);

    expect(fn () => $this->service->place($this->reserva, $this->cliente, $lineas))->toThrow(InvalidOrder::class);
    expect(Pedido::count())->toBe(0);
});

it('does not reveal the state of the reservation of someone else', function () {
    $ajenaCancelada = Reserva::factory()->cancelada()->create();

    expect(fn () => $this->service->place($ajenaCancelada, $this->cliente, ($this->items)()))->toThrow(AuthorizationException::class);
});
