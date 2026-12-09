<?php

use App\Models\ItemPedido;
use App\Models\Mesa;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\Plato;
use App\Models\Reserva;
use App\Models\Turno;
use App\Models\User;
use App\Services\SalesReport;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->seed();

    $this->administrador = User::factory()->administrador()->create();
    $this->reporte = app(SalesReport::class);

    // Un pago cobrado en un momento dado, con su reserva completada de ese día.
    $this->pago = function (string $cuando, float $monto): Pago {
        $momento = CarbonImmutable::parse($cuando);
        $reserva = Reserva::factory()->completada()->create(['fecha_reserva' => $momento->toDateString()]);

        return Pago::factory()->create(['reserva_id' => $reserva->id, 'monto' => $monto, 'fecha_pago' => $momento]);
    };

    // Una cuenta pagada con sus líneas: [plato, cantidad].
    $this->cuentaPagada = function (array $lineas, string $cuando = '2026-12-05 21:00'): Reserva {
        $pago = ($this->pago)($cuando, 0);
        $pedido = Pedido::factory()->entregado()->create(['reserva_id' => $pago->reserva_id]);

        foreach ($lineas as [$plato, $cantidad]) {
            ItemPedido::factory()->create(['pedido_id' => $pedido->id, 'plato_id' => $plato->id, 'cantidad' => $cantidad]);
        }

        return $pago->reserva;
    };
});

// ---------- Ventas por día ----------

it('groups payments by day', function () {
    ($this->pago)('2026-12-03 13:10', 100.50);
    ($this->pago)('2026-12-03 21:45', 49.50);
    ($this->pago)('2026-12-05 20:00', 80);
    ($this->pago)('2026-12-06 00:00', 999); // fuera del rango
    ($this->pago)('2026-12-02 23:59', 999); // fuera del rango

    $dias = $this->reporte->daily(CarbonImmutable::parse('2026-12-03'), CarbonImmutable::parse('2026-12-05'));

    // Un día sin cobros sale con 0.00: la gráfica no se salta días.
    expect($dias->all())->toBe([
        ['fecha' => '2026-12-03', 'total' => '150.00'],
        ['fecha' => '2026-12-04', 'total' => '0.00'],
        ['fecha' => '2026-12-05', 'total' => '80.00'],
    ]);
});

it('gives one day when from and to are the same', function () {
    ($this->pago)('2026-12-04 21:00', 35);

    $dias = $this->reporte->daily(CarbonImmutable::parse('2026-12-04'), CarbonImmutable::parse('2026-12-04'));

    expect($dias->all())->toBe([['fecha' => '2026-12-04', 'total' => '35.00']]);
});

// ---------- Platos más pedidos ----------

it('ranks dishes by quantity', function () {
    $lomo = Plato::factory()->create(['nombre' => 'Lomo saltado']);
    $ceviche = Plato::factory()->create(['nombre' => 'Ceviche clásico']);
    $suspiro = Plato::factory()->create(['nombre' => 'Suspiro limeño']);
    $causa = Plato::factory()->create(['nombre' => 'Causa limeña']);

    ($this->cuentaPagada)([[$lomo, 2], [$ceviche, 1], [$suspiro, 3]]);
    ($this->cuentaPagada)([[$lomo, 3], [$ceviche, 3], [$causa, 1]]);

    // Lomo 5, ceviche 4, suspiro 3; con empate se ordena por nombre. La causa queda fuera del top 3.
    expect($this->reporte->topItems(3)->all())->toBe([
        ['nombre' => 'Lomo saltado', 'cantidad' => 5],
        ['nombre' => 'Ceviche clásico', 'cantidad' => 4],
        ['nombre' => 'Suspiro limeño', 'cantidad' => 3],
    ]);
});

it('counts only paid accounts in the ranking, inside the dates when given', function () {
    $lomo = Plato::factory()->create(['nombre' => 'Lomo saltado']);
    $ceviche = Plato::factory()->create(['nombre' => 'Ceviche clásico']);

    ($this->cuentaPagada)([[$lomo, 2]], '2026-12-05 21:00');
    ($this->cuentaPagada)([[$ceviche, 7]], '2026-11-20 21:00'); // fuera del rango

    // Una mesa sentada que todavía no paga no es una venta.
    $sinPagar = Pedido::factory()->entregado()->create(['reserva_id' => Reserva::factory()->sentada()->create()->id]);
    ItemPedido::factory()->create(['pedido_id' => $sinPagar->id, 'plato_id' => $lomo->id, 'cantidad' => 9]);

    $top = $this->reporte->topItems(5, CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2026-12-07'));

    expect($top->all())->toBe([['nombre' => 'Lomo saltado', 'cantidad' => 2]]);
    expect($this->reporte->topItems(5)->pluck('nombre')->all())->toBe(['Ceviche clásico', 'Lomo saltado']);
});

it('keeps a soft-deleted dish in the ranking with its name', function () {
    $lomo = Plato::factory()->create(['nombre' => 'Lomo saltado']);
    ($this->cuentaPagada)([[$lomo, 4]]);
    $lomo->delete();

    expect($this->reporte->topItems(5)->all())->toBe([['nombre' => 'Lomo saltado', 'cantidad' => 4]]);
});

// ---------- Ocupación ----------

it('computes occupancy between 0 and 1', function () {
    // El local queda con 2 mesas activas y 2 turnos activos: 4 lugares en el día.
    Mesa::query()->update(['activa' => false]);
    Turno::query()->update(['activo' => false]);
    [$mesa1, $mesa2] = Mesa::factory()->count(2)->create();
    Mesa::factory()->inactiva()->create();
    [$almuerzo, $cena] = Turno::factory()->count(2)->create();

    $dia = CarbonImmutable::parse('2026-12-05');
    $reserva = fn (Mesa $mesa, Turno $turno) => ['mesa_id' => $mesa->id, 'turno_id' => $turno->id, 'fecha_reserva' => $dia->toDateString()];

    Reserva::factory()->sentada()->create($reserva($mesa1, $almuerzo));
    Reserva::factory()->completada()->create($reserva($mesa2, $almuerzo));
    // Ni las confirmadas (todavía no llegan) ni las canceladas ni las de otro día cuentan.
    Reserva::factory()->create($reserva($mesa1, $cena));
    Reserva::factory()->cancelada()->create($reserva($mesa2, $cena));
    Reserva::factory()->completada()->create(['mesa_id' => $mesa2->id, 'turno_id' => $cena->id, 'fecha_reserva' => '2026-12-06']);

    $ocupacion = $this->reporte->occupancy($dia);

    expect($ocupacion)->toBe(0.5)
        ->and($ocupacion)->toBeGreaterThanOrEqual(0.0)->toBeLessThanOrEqual(1.0);
    expect($this->reporte->occupancy(CarbonImmutable::parse('2026-12-04')))->toBe(0.0);
});

it('gives 0 occupancy when the place has no active tables', function () {
    Mesa::query()->update(['activa' => false]);

    expect($this->reporte->occupancy(CarbonImmutable::parse('2026-12-05')))->toBe(0.0);
});

// ---------- La página ----------

it('shows the report page to the administrator with the totals of the range', function () {
    ($this->pago)('2026-12-03 21:00', 150);
    ($this->pago)('2026-12-05 21:00', 80.25);
    $lomo = Plato::factory()->create(['nombre' => 'Lomo saltado']);
    ($this->cuentaPagada)([[$lomo, 2]], '2026-12-04 21:00');

    $this->actingAs($this->administrador)->get('/reportes?desde=2026-12-01&hasta=2026-12-07')
        ->assertOk()
        ->assertSee('Reporte de ventas')
        ->assertSee('S/ 230.25')      // total del rango
        ->assertSee('3 cuentas')      // incluida la de S/ 0.00
        ->assertSee('Lomo saltado')
        ->assertSee('data-reporte', false);
});

it('starts with the last 14 days when no dates are given', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-09 12:00'));

    $this->actingAs($this->administrador)->get('/reportes')
        ->assertOk()
        ->assertSee('value="2026-11-26"', false)
        ->assertSee('value="2026-12-09"', false);
});

it('rejects a range that is reversed or too long', function (array $consulta) {
    $this->actingAs($this->administrador)->from('/reportes')->get('/reportes?'.http_build_query($consulta))
        ->assertRedirect('/reportes')
        ->assertSessionHasErrors();
})->with([
    'al revés' => [['desde' => '2026-12-07', 'hasta' => '2026-12-01']],
    'más de 92 días' => [['desde' => '2026-01-01', 'hasta' => '2026-12-01']],
    'no es fecha' => [['desde' => 'ayer', 'hasta' => '2026-12-01']],
]);

it('does not let the staff or a client see the report', function (string $quien) {
    $usuario = User::factory()->{$quien}()->create();

    $this->actingAs($usuario)->get('/reportes')->assertForbidden();
})->with(['personal', 'cliente']);

it('sends a guest to the login page', function () {
    $this->get('/reportes')->assertRedirect('/login');
});
