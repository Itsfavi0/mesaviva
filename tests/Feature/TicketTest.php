<?php

use App\Exceptions\Payment\OrdersStillPending;
use App\Exceptions\Payment\ReservationNotPayable;
use App\Exceptions\Payment\TicketChanged;
use App\Models\ItemPedido;
use App\Models\MetodoPago;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\Plato;
use App\Models\Reserva;
use App\Models\User;
use App\Services\TicketService;
use Illuminate\Database\QueryException;

beforeEach(function () {
    $this->seed();

    $this->cliente = User::factory()->cliente()->create(['name' => 'Ana Quispe']);
    $this->personal = User::factory()->personal()->create();
    $this->administrador = User::factory()->administrador()->create();

    // Una reserva sentada de Ana y dos platos con precio conocido.
    $this->reserva = Reserva::factory()->sentada()->create(['user_id' => $this->cliente->id]);
    $this->lomo = Plato::factory()->create(['nombre' => 'Lomo saltado', 'precio' => 58.50]);
    $this->ceviche = Plato::factory()->create(['nombre' => 'Ceviche clásico', 'precio' => 42.00]);

    $this->tarjeta = MetodoPago::where('codigo', 'tarjeta')->firstOrFail();

    // Una ronda ya entregada con sus líneas: [plato, cantidad].
    $this->ronda = function (array $lineas, ?Reserva $reserva = null, string $estado = 'entregado') {
        $factory = Pedido::factory();
        $factory = match ($estado) {
            'entregado' => $factory->entregado(),
            'listo' => $factory->listo(),
            'preparando' => $factory->enPreparacion(),
            default => $factory,
        };
        $pedido = $factory->create(['reserva_id' => ($reserva ?? $this->reserva)->id]);

        foreach ($lineas as [$plato, $cantidad]) {
            ItemPedido::factory()->create(['pedido_id' => $pedido->id, 'plato_id' => $plato->id, 'cantidad' => $cantidad]);
        }

        return $pedido;
    };

    $this->servicio = app(TicketService::class);
});

// ---------- El total ----------

it('sums all rounds of the reservation', function () {
    ($this->ronda)([[$this->lomo, 2], [$this->ceviche, 1]]); // 117,00 + 42,00
    ($this->ronda)([[$this->ceviche, 2]]);                   // 84,00

    // Una ronda de otra reserva no cuenta.
    ($this->ronda)([[$this->lomo, 5]], Reserva::factory()->sentada()->create());

    expect($this->servicio->total($this->reserva))->toBe('243.00');
});

it('gives 0.00 for a reservation without rounds', function () {
    expect($this->servicio->total($this->reserva))->toBe('0.00');
});

it('keeps showing and charging a soft-deleted dish with its original price', function () {
    ($this->ronda)([[$this->lomo, 2]]);

    // Después de pedirlo, el lomo sube de precio y luego sale del menú.
    $this->lomo->update(['precio' => 70]);
    $this->lomo->delete();

    expect($this->servicio->total($this->reserva))->toBe('117.00');

    $this->actingAs($this->administrador)->get("/reservas/{$this->reserva->id}/ticket")
        ->assertOk()
        ->assertSee('Lomo saltado')
        ->assertSee('S/ 117.00');
});

// ---------- El pago ----------

it('registers a payment and completes the reservation', function () {
    ($this->ronda)([[$this->lomo, 2], [$this->ceviche, 1]]);

    $pago = $this->servicio->pay($this->reserva, $this->tarjeta);

    expect($pago->monto)->toBe('159.00')
        ->and($pago->metodo_pago_id)->toBe($this->tarjeta->id)
        ->and($pago->fecha_pago)->not->toBeNull()
        ->and($this->reserva->fresh()->estado->codigo)->toBe('completada')
        // Sigue bloqueando la mesa hasta que termine el día, como una reserva sentada.
        ->and($this->reserva->fresh()->activa)->toBe(1)
        ->and(Pago::count())->toBe(1);
});

it('lets a table that ordered nothing pay 0.00 and leave', function () {
    $pago = $this->servicio->pay($this->reserva, $this->tarjeta);

    expect($pago->monto)->toBe('0.00')
        ->and($this->reserva->fresh()->estado->codigo)->toBe('completada');
});

it('does not charge twice', function () {
    ($this->ronda)([[$this->lomo, 1]]);
    $this->servicio->pay($this->reserva, $this->tarjeta);

    expect(fn () => $this->servicio->pay($this->reserva->fresh(), $this->tarjeta))->toThrow(ReservationNotPayable::class)
        ->and(Pago::count())->toBe(1);
});

it('does not charge twice even from an old copy of the reservation', function () {
    ($this->ronda)([[$this->lomo, 1]]);
    $copiaVieja = Reserva::find($this->reserva->id);

    $this->servicio->pay($this->reserva, $this->tarjeta);

    // La copia todavía dice «sentada», pero en la base ya está completada.
    expect(fn () => $this->servicio->pay($copiaVieja, $this->tarjeta))->toThrow(ReservationNotPayable::class)
        ->and(Pago::count())->toBe(1);
});

it('only charges a seated reservation', function (?string $estado) {
    $factory = $estado === null ? Reserva::factory() : Reserva::factory()->{$estado}();
    $reserva = $factory->create(['fecha_reserva' => now()->toDateString()]);

    expect(fn () => $this->servicio->pay($reserva, $this->tarjeta))->toThrow(ReservationNotPayable::class)
        ->and(Pago::count())->toBe(0);
})->with(['confirmada' => [null], 'cancelada' => ['cancelada'], 'no se presentó' => ['noPresentado']]);

it('refuses to charge while a round has not been delivered', function () {
    ($this->ronda)([[$this->lomo, 1]]);
    ($this->ronda)([[$this->ceviche, 1]], estado: 'listo');

    expect(fn () => $this->servicio->pay($this->reserva, $this->tarjeta))->toThrow(OrdersStillPending::class)
        ->and(Pago::count())->toBe(0)
        ->and($this->reserva->fresh()->estado->codigo)->toBe('sentada');
});

it('closes the reservation for new rounds once it is paid', function () {
    $this->servicio->pay($this->reserva, $this->tarjeta);

    $this->actingAs($this->personal)
        ->postJson("/reservas/{$this->reserva->id}/pedidos", ['items' => [['plato_id' => $this->lomo->id, 'cantidad' => 1]]])
        ->assertUnprocessable();
});

// ---------- La página del ticket ----------

it('shows the printable ticket with every round, the table and the total', function () {
    ($this->ronda)([[$this->lomo, 2]]);
    ($this->ronda)([[$this->ceviche, 1]]);

    $this->actingAs($this->administrador)->get("/reservas/{$this->reserva->id}/ticket")
        ->assertOk()
        ->assertSee('Mesa '.$this->reserva->mesa->numero)
        ->assertSee('Ana Quispe')
        ->assertSee('Ronda 1')
        ->assertSee('Ronda 2')
        ->assertSee('Lomo saltado')
        ->assertSee('Ceviche clásico')
        ->assertSee('S/ 159.00')
        ->assertSee('Cobrar');
});

it('warns on the ticket that a round is still in the kitchen', function () {
    ($this->ronda)([[$this->lomo, 1]], estado: 'preparando');

    $html = $this->actingAs($this->administrador)->get("/reservas/{$this->reserva->id}/ticket")
        ->assertOk()->getContent();

    // Dos avisos: en la ronda y encima del formulario de cobro.
    expect(substr_count($html, 'todavía no se entregó'))->toBe(2);
});

it('disables the pay button while a round has not been delivered', function () {
    ($this->ronda)([[$this->lomo, 1]], estado: 'preparando');
    $html = $this->actingAs($this->administrador)->get("/reservas/{$this->reserva->id}/ticket")->getContent();

    expect($html)->toMatch('/<button[^>]*\sdisabled[^>]*>\s*Cobrar\s*<\/button>/');
});

it('leaves the pay button enabled when everything was delivered', function () {
    ($this->ronda)([[$this->lomo, 1]]);
    $html = $this->actingAs($this->administrador)->get("/reservas/{$this->reserva->id}/ticket")->getContent();

    expect($html)->not->toMatch('/<button[^>]*\sdisabled[^>]*>\s*Cobrar\s*<\/button>/')
        ->and($html)->toContain('name="total_visto" value="58.50"');
});

it('shows a note with HTML as plain text on the ticket', function () {
    $pedido = ($this->ronda)([[$this->lomo, 1]]);
    $pedido->items()->update(['notas' => '<script>alert(1)</script>']);

    $this->actingAs($this->administrador)->get("/reservas/{$this->reserva->id}/ticket")
        ->assertOk()
        ->assertDontSee('<script>alert(1)</script>', false)
        ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
});

it('shows a line whose total has cents other than .00 and .50', function () {
    $plato = Plato::factory()->create(['nombre' => 'Causa limeña', 'precio' => 19.99]);
    ($this->ronda)([[$plato, 3]]);

    expect($this->servicio->total($this->reserva))->toBe('59.97');

    $this->actingAs($this->administrador)->get("/reservas/{$this->reserva->id}/ticket")
        ->assertOk()
        ->assertSee('S/ 59.97');
});

it('shows the payment on the ticket of a completed reservation, without the pay form', function () {
    ($this->ronda)([[$this->lomo, 1]]);
    $this->servicio->pay($this->reserva, $this->tarjeta);

    $this->actingAs($this->administrador)->get("/reservas/{$this->reserva->id}/ticket")
        ->assertOk()
        ->assertSee('Pagado')
        ->assertSee('con tarjeta')
        ->assertDontSee('Cobrar');
});

it('does not let the staff or a client see the ticket or pay', function (string $quien) {
    $usuario = $this->{$quien};

    $this->actingAs($usuario)->get("/reservas/{$this->reserva->id}/ticket")->assertForbidden();
    $this->actingAs($usuario)->post("/reservas/{$this->reserva->id}/pago", ['metodo_pago_id' => $this->tarjeta->id])->assertForbidden();

    expect(Pago::count())->toBe(0);
})->with(['personal', 'cliente']);

it('sends a guest to the login page', function () {
    $this->get("/reservas/{$this->reserva->id}/ticket")->assertRedirect('/login');
});

// ---------- Cobrar desde la web ----------

it('lets the administrator charge from the ticket page', function () {
    ($this->ronda)([[$this->lomo, 2]]);

    $this->actingAs($this->administrador)
        ->post("/reservas/{$this->reserva->id}/pago", ['metodo_pago_id' => $this->tarjeta->id, 'total_visto' => '117.00'])
        ->assertRedirect("/reservas/{$this->reserva->id}/ticket")
        ->assertSessionHas('status');

    expect(Pago::sole()->monto)->toBe('117.00')
        ->and($this->reserva->fresh()->estado->codigo)->toBe('completada');
});

it('sends back to the ticket with a message when it cannot charge', function () {
    ($this->ronda)([[$this->lomo, 1]], estado: 'recibido');

    $this->actingAs($this->administrador)
        ->post("/reservas/{$this->reserva->id}/pago", ['metodo_pago_id' => $this->tarjeta->id, 'total_visto' => '58.50'])
        ->assertRedirect("/reservas/{$this->reserva->id}/ticket")
        ->assertSessionHas('error');

    expect(Pago::count())->toBe(0);
});

it('requires a valid payment method', function (mixed $metodo) {
    $this->actingAs($this->administrador)
        ->post("/reservas/{$this->reserva->id}/pago", ['metodo_pago_id' => $metodo, 'total_visto' => '0.00'])
        ->assertSessionHasErrors('metodo_pago_id');

    expect(Pago::count())->toBe(0);
})->with([null, 999999, 'tarjeta']);

// ---------- «Mesas de hoy» lleva al ticket ----------

it('links a seated table to its bill on the administrator screen', function () {
    $this->actingAs($this->administrador)->get('/mesas?turno_id='.$this->reserva->turno_id)
        ->assertOk()
        ->assertSee("/reservas/{$this->reserva->id}/ticket", false)
        ->assertSee('Cuenta');
});

it('does not show the bill button to the staff', function () {
    $this->actingAs($this->personal)->get('/mesas?turno_id='.$this->reserva->turno_id)
        ->assertOk()
        ->assertDontSee("/reservas/{$this->reserva->id}/ticket", false);
});

// ---------- Revisión de los Hitos 6 y 7: el monto que se vio, un solo pago por reserva ----------

it('refuses to charge when the total changed after the administrator saw it', function () {
    ($this->ronda)([[$this->lomo, 2]]);               // el administrador ve S/ 117.00
    ($this->ronda)([[$this->ceviche, 1]]);            // después se entrega un postre más: S/ 159.00

    expect(fn () => $this->servicio->pay($this->reserva, $this->tarjeta, '117.00'))->toThrow(TicketChanged::class)
        ->and(Pago::count())->toBe(0)
        ->and($this->reserva->fresh()->estado->codigo)->toBe('sentada');
});

it('charges when the total seen is still the real one', function () {
    ($this->ronda)([[$this->lomo, 2]]);

    $pago = $this->servicio->pay($this->reserva, $this->tarjeta, '117.00');

    expect($pago->monto)->toBe('117.00');
});

it('sends the administrator back to the ticket with the new total when it changed', function () {
    ($this->ronda)([[$this->lomo, 2]]);
    ($this->ronda)([[$this->ceviche, 1]]);

    $this->actingAs($this->administrador)
        ->post("/reservas/{$this->reserva->id}/pago", ['metodo_pago_id' => $this->tarjeta->id, 'total_visto' => '117.00'])
        ->assertRedirect("/reservas/{$this->reserva->id}/ticket")
        ->assertSessionHas('error');

    expect(Pago::count())->toBe(0);
});

it('requires the total that the administrator saw', function (mixed $visto) {
    ($this->ronda)([[$this->lomo, 1]]);

    $this->actingAs($this->administrador)
        ->post("/reservas/{$this->reserva->id}/pago", ['metodo_pago_id' => $this->tarjeta->id, 'total_visto' => $visto])
        ->assertSessionHasErrors('total_visto');

    expect(Pago::count())->toBe(0);
})->with([null, 'mucho', '58,50', '-1.00', '58.5']);

it('tells a second administrator that the account was already charged', function () {
    ($this->ronda)([[$this->lomo, 1]]);
    $this->servicio->pay($this->reserva, $this->tarjeta);

    expect(fn () => $this->servicio->pay($this->reserva->fresh(), $this->tarjeta))
        ->toThrow(ReservationNotPayable::class, 'ya se cobró');
});

it('does not let the database hold two payments for one reservation', function () {
    ($this->ronda)([[$this->lomo, 1]]);
    $this->servicio->pay($this->reserva, $this->tarjeta);

    expect(fn () => Pago::create([
        'reserva_id' => $this->reserva->id,
        'metodo_pago_id' => $this->tarjeta->id,
        'monto' => '1.00',
        'fecha_pago' => now(),
    ]))->toThrow(QueryException::class);
});
