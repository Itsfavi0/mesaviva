<?php

use App\Models\Mesa;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\Reserva;
use App\Services\SalesReport;
use App\Services\TicketService;
use Carbon\CarbonImmutable;
use Database\Seeders\VentasDemoSeeder;

// Ventas de demostración para ver el reporte con datos. «Hoy»: domingo 10 de enero de 2027 (hora de Lima).
beforeEach(function () {
    $this->seed();
    $this->travelTo(CarbonImmutable::parse('2027-01-10 12:00', 'America/Lima'));

    foreach ([2, 4, 4, 6, 8, 4, 4, 2] as $i => $capacidad) {
        Mesa::factory()->create(['numero' => $i + 1, 'capacidad' => $capacidad]);
    }
});

it('creates paid accounts on the last 10 open days, not today', function () {
    $this->seed(VentasDemoSeeder::class);

    $dias = Pago::query()->selectRaw('DATE(fecha_pago) AS dia')->distinct()->pluck('dia');

    expect($dias)->toHaveCount(VentasDemoSeeder::DIAS)
        ->and($dias->max())->toBeLessThan('2027-01-10');

    // El reporte de esos días tiene ventas, platos y ocupación.
    $reporte = app(SalesReport::class);
    $desde = CarbonImmutable::parse($dias->min());
    expect($reporte->daily($desde, CarbonImmutable::parse('2027-01-09'))->sum(fn ($d) => (float) $d['total']))->toBeGreaterThan(0)
        ->and($reporte->topItems(5))->not->toBeEmpty()
        ->and($reporte->occupancy($desde))->toBeGreaterThan(0.0);
});

it('charges each account exactly the total of its delivered rounds', function () {
    $this->seed(VentasDemoSeeder::class);

    $tickets = app(TicketService::class);
    $reserva = Reserva::where('notas', VentasDemoSeeder::MARCA)->with('estado', 'pagos', 'pedidos.estado')->firstOrFail();

    expect($reserva->estado->codigo)->toBe('completada')
        ->and($reserva->pagos)->toHaveCount(1)
        ->and($reserva->pagos->first()->monto)->toBe($tickets->total($reserva))
        ->and($reserva->pedidos->pluck('estado.codigo')->unique()->all())->toBe(['entregado']);
});

it('can run again without duplicating and leaves other reservations alone', function () {
    $ajena = Reserva::factory()->completada()->create(['fecha_reserva' => '2027-01-08']);
    Pago::factory()->create(['reserva_id' => $ajena->id, 'monto' => 99]);

    $this->seed(VentasDemoSeeder::class);
    $primera = [Reserva::count(), Pago::count(), Pedido::count(), Pago::sum('monto')];

    $this->seed(VentasDemoSeeder::class);

    expect([Reserva::count(), Pago::count(), Pedido::count(), Pago::sum('monto')])->toBe($primera)
        ->and(Reserva::find($ajena->id))->not->toBeNull()
        ->and(Pago::where('reserva_id', $ajena->id)->value('monto'))->toBe('99.00');
});

it('does nothing without active tables', function () {
    Mesa::query()->update(['activa' => false]);

    $this->seed(VentasDemoSeeder::class);

    expect(Pago::count())->toBe(0);
});

it('refuses to create demo sales in production', function () {
    app()->detectEnvironment(fn () => 'production');

    (new VentasDemoSeeder)->run();

    expect(Pago::count())->toBe(0);
});
