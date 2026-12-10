<?php

use App\Models\DiaAtencion;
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
use Illuminate\Support\Facades\DB;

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

it('explains a range that is reversed or too long on the same page, keeping what was typed', function (array $consulta) {
    $this->actingAs($this->administrador)->get('/reportes?'.http_build_query($consulta))
        ->assertOk()
        ->assertSee('value="'.$consulta['desde'].'"', false)
        ->assertSee('role="alert"', false);
})->with([
    'al revés' => [['desde' => '2026-12-07', 'hasta' => '2026-12-01']],
    'más de 92 días' => [['desde' => '2026-01-01', 'hasta' => '2026-12-01']],
    'no es fecha' => [['desde' => 'ayer', 'hasta' => '2026-12-01']],
]);

it('does not break with array parameters or a single date', function (string $consulta) {
    $this->actingAs($this->administrador)->get('/reportes?'.$consulta)->assertOk();
})->with(['arreglo' => 'desde[]=x&hasta[0][]=y', 'solo desde' => 'desde=2026-12-01', 'solo hasta' => 'hasta=2026-12-01']);

it('accepts exactly 92 days', function () {
    $this->actingAs($this->administrador)->get('/reportes?desde=2026-09-01&hasta=2026-12-01')
        ->assertOk()
        ->assertDontSee('role="alert"', false);
});

it('does not let the staff or a client see the report', function (string $quien) {
    $usuario = User::factory()->{$quien}()->create();

    $this->actingAs($usuario)->get('/reportes')->assertForbidden();
})->with(['personal', 'cliente']);

it('sends a guest to the login page', function () {
    $this->get('/reportes')->assertRedirect('/login');
});

// ---------- Revisión de los Hitos 6 y 7: la ocupación por día ----------

beforeEach(function () {
    // Un local de 2 mesas y 2 turnos (almuerzo 12:00 y cena 19:00): 4 lugares en un día completo.
    $this->localPequeno = function () {
        Mesa::query()->update(['activa' => false]);
        Turno::query()->update(['activo' => false]);
        $this->mesas = Mesa::factory()->count(2)->create();
        $this->almuerzo = Turno::factory()->create(['hora_inicio' => '12:00:00', 'hora_fin' => '13:30:00']);
        $this->cena = Turno::factory()->create(['hora_inicio' => '19:00:00', 'hora_fin' => '20:30:00']);
    };

    $this->llegada = fn (string $dia, $mesa, $turno, string $estado = 'sentada') => Reserva::factory()->{$estado}()->create([
        'mesa_id' => $mesa->id, 'turno_id' => $turno->id, 'fecha_reserva' => $dia,
    ]);
});

it('counts today only against the shifts that already started', function () {
    ($this->localPequeno)();
    $this->travelTo(CarbonImmutable::parse('2026-12-09 15:00')); // miércoles, ya empezó el almuerzo
    ($this->llegada)('2026-12-09', $this->mesas[0], $this->almuerzo);

    $hoy = $this->reporte->occupancyByDay(CarbonImmutable::parse('2026-12-09'), CarbonImmutable::parse('2026-12-09'))->first();

    // 1 llegada entre 2 mesas × 1 turno que ya empezó (no entre 4 lugares del día completo).
    expect($hoy['ocupacion'])->toBe(0.5)->and($hoy['motivo'])->toBeNull();
});

it('gives no occupancy for today before the first shift starts', function () {
    ($this->localPequeno)();
    $this->travelTo(CarbonImmutable::parse('2026-12-09 11:00'));

    $hoy = $this->reporte->occupancyByDay(CarbonImmutable::parse('2026-12-09'), CarbonImmutable::parse('2026-12-09'))->first();

    expect($hoy['ocupacion'])->toBeNull()->and($hoy['motivo'])->toBe('por_empezar');
});

it('gives no occupancy for future days and for days the place is closed', function () {
    ($this->localPequeno)();
    $this->travelTo(CarbonImmutable::parse('2026-12-09 15:00'));
    DiaAtencion::where('dia_semana', 1)->update(['abierto' => false]); // lunes cerrado

    $dias = $this->reporte->occupancyByDay(CarbonImmutable::parse('2026-12-07'), CarbonImmutable::parse('2026-12-10'))->keyBy('fecha');

    expect($dias['2026-12-07']['motivo'])->toBe('cerrado')      // lunes, cerrado y sin llegadas
        ->and($dias['2026-12-08']['ocupacion'])->toBe(0.0)      // martes abierto y vacío: 0 %, no «cerrado»
        ->and($dias['2026-12-10']['motivo'])->toBe('futuro');
});

it('keeps a past day that had guests as open even if the place closes that weekday later', function () {
    ($this->localPequeno)();
    $this->travelTo(CarbonImmutable::parse('2026-12-09 15:00'));
    ($this->llegada)('2026-12-07', $this->mesas[0], $this->cena, 'completada'); // un lunes con ventas
    DiaAtencion::where('dia_semana', 1)->update(['abierto' => false]);          // desde ahora cierra los lunes

    $lunes = $this->reporte->occupancyByDay(CarbonImmutable::parse('2026-12-07'), CarbonImmutable::parse('2026-12-07'))->first();

    expect($lunes['ocupacion'])->toBe(0.25)->and($lunes['motivo'])->toBeNull();
});

it('ignores guests of tables and shifts that are no longer active', function () {
    ($this->localPequeno)();
    $this->travelTo(CarbonImmutable::parse('2026-12-09 15:00'));
    ($this->llegada)('2026-12-08', $this->mesas[0], $this->almuerzo);
    ($this->llegada)('2026-12-08', $this->mesas[1], $this->cena);

    $this->cena->update(['activo' => false]); // sin la cena quedan 2 lugares: 2 mesas × almuerzo

    $dia = $this->reporte->occupancyByDay(CarbonImmutable::parse('2026-12-08'), CarbonImmutable::parse('2026-12-08'))->first();

    expect($dia['ocupacion'])->toBe(0.5); // solo la llegada del almuerzo, no 2 de 2
});

it('computes the occupancy of a whole range with a handful of queries', function () {
    ($this->localPequeno)();
    $this->travelTo(CarbonImmutable::parse('2026-12-09 15:00'));

    DB::enableQueryLog();
    $dias = $this->reporte->occupancyByDay(CarbonImmutable::parse('2026-09-10'), CarbonImmutable::parse('2026-12-09'));
    $consultas = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($dias)->toHaveCount(91)->and($consultas)->toBeLessThanOrEqual(5);
});

it('shows why a day has no occupancy and the year and month of the dates', function () {
    ($this->localPequeno)();
    $this->travelTo(CarbonImmutable::parse('2027-01-05 15:00'));
    ($this->pago)('2026-12-25 21:00', 120);

    $this->actingAs($this->administrador)->get('/reportes?desde=2026-12-20&hasta=2027-01-08')
        ->assertOk()
        ->assertSee('20 de diciembre de 2026')
        ->assertSee('8 de enero de 2027')
        ->assertSee('viernes 25 de diciembre')
        ->assertSee('Todavía no');
});

// ---------- Asistencia (el reporte cuando no hay pedidos) ----------

it('counts the arrivals, the no-shows and the cancellations of a range', function () {
    $dia = '2026-12-05';
    Reserva::factory()->sentada()->create(['fecha_reserva' => $dia]);
    Reserva::factory()->completada()->create(['fecha_reserva' => $dia]);
    Reserva::factory()->noPresentado()->create(['fecha_reserva' => $dia]);
    Reserva::factory()->cancelada()->create(['fecha_reserva' => $dia]);
    Reserva::factory()->create(['fecha_reserva' => $dia]); // confirmada: todavía no llega
    Reserva::factory()->completada()->create(['fecha_reserva' => '2026-12-20']); // fuera del rango

    $asistencia = $this->reporte->attendance(CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2026-12-10'));

    expect($asistencia)->toMatchArray(['reservas' => 5, 'llegaron' => 2, 'no_presentado' => 1, 'canceladas' => 1, 'por_llegar' => 1])
        // La asistencia se mide entre quienes tenían que llegar: llegaron ÷ (llegaron + no se presentaron).
        ->and($asistencia['asistencia'])->toBe(0.6667);
});

it('gives no attendance rate when nobody was due to arrive', function () {
    Reserva::factory()->cancelada()->create(['fecha_reserva' => '2026-12-05']);

    $asistencia = $this->reporte->attendance(CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2026-12-10'));

    expect($asistencia['asistencia'])->toBeNull()
        ->and($this->reporte->attendance(CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-02'))['reservas'])->toBe(0);
});
