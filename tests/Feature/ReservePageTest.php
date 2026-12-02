<?php

use App\Models\DiaAtencion;
use App\Models\Turno;
use App\Models\User;
use App\Services\ReservationService;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->seed();

    // Un lunes a mediodía, hora de Lima: así «hoy» y la ventana de fechas son siempre las mismas.
    $this->travelTo(CarbonImmutable::parse('2027-01-11 12:00', 'America/Lima'));

    // Los siete días abiertos, sin depender de lo que decida R1 para el seeder.
    DiaAtencion::query()->update(['abierto' => true]);

    $this->cliente = User::factory()->cliente()->create();

    // La página entrega su configuración a JavaScript en un atributo `data-config` (JSON).
    $this->configuracionDe = function ($respuesta): array {
        preg_match('/data-config="([^"]*)"/', $respuesta->getContent(), $coincidencia);

        return json_decode(html_entity_decode($coincidencia[1] ?? '', ENT_QUOTES), true) ?? [];
    };
});

it('renders the reserve page for a cliente', function () {
    $this->actingAs($this->cliente)
        ->get('/reservar')
        ->assertOk()
        ->assertSee('Reservar una mesa')
        ->assertSee('Piso 1')
        ->assertSee('Piso 2')
        ->assertSee('id="reserve-map"', false);
});

it('asks a visitor without a session to log in', function () {
    $this->get('/reservar')->assertRedirect(route('login'));
});

it('is reachable by name and linked from the menu', function () {
    expect(route('reservar'))->toEndWith('/reservar');

    $this->actingAs($this->cliente)->get(route('reservas.index'))->assertSee(route('reservar'), false);
});

it('offers only the active shifts', function () {
    $activo = Turno::factory()->create(['nombre' => 'Turno de prueba', 'hora_inicio' => '17:10:00', 'hora_fin' => '18:40:00', 'activo' => true]);
    $inactivo = Turno::factory()->create(['nombre' => 'Turno apagado', 'hora_inicio' => '15:05:00', 'hora_fin' => '16:35:00', 'activo' => false]);

    $configuracion = ($this->configuracionDe)($this->actingAs($this->cliente)->get('/reservar'));
    $ids = collect($configuracion['turnos'])->pluck('id');

    expect($ids)->toContain($activo->id)->not->toContain($inactivo->id);

    $turno = collect($configuracion['turnos'])->firstWhere('id', $activo->id);
    expect($turno['nombre'])->toBe('Turno de prueba')->and($turno['inicio'])->toBe('17:10')->and($turno['fin'])->toBe('18:40');
});

it('tells the page which weekdays are open, so closed days cannot be picked', function () {
    DiaAtencion::where('dia_semana', 1)->update(['abierto' => false]); // lunes

    $configuracion = ($this->configuracionDe)($this->actingAs($this->cliente)->get('/reservar'));

    expect($configuracion['dias_abiertos'])->not->toContain(1)->toContain(2)->toContain(0);
});

it('gives the page the booking window and the endpoints it needs', function () {
    $configuracion = ($this->configuracionDe)($this->actingAs($this->cliente)->get('/reservar'));

    expect($configuracion['fecha_minima'])->toBe('2027-01-11')
        ->and($configuracion['hora_actual'])->toBe('12:00')
        ->and($configuracion['fecha_maxima'])->toBe(CarbonImmutable::parse('2027-01-11')->addDays(ReservationService::DIAS_MAXIMOS_ADELANTE)->toDateString())
        ->and($configuracion['urls']['disponibilidad'])->toEndWith('/reservas/disponibilidad')
        ->and($configuracion['urls']['reservar'])->toEndWith('/reservas')
        ->and($configuracion['urls']['mis_reservas'])->toEndWith('/mis-reservas');
});

it('draws the hall from the salon config file, not from the database', function () {
    config(['salon.ancho' => 30, 'salon.fondo' => 20]);

    $configuracion = ($this->configuracionDe)($this->actingAs($this->cliente)->get('/reservar'));

    expect($configuracion['salon']['ancho'])->toBe(30)
        ->and($configuracion['salon']['fondo'])->toBe(20)
        ->and($configuracion['salon']['pisos'])->toHaveKeys([1, 2])
        ->and($configuracion['salon']['pisos'][1]['nombre'])->toBe('Salón principal');
});

it('has a staircase inside the hall on each floor', function () {
    expect(config('salon.ancho'))->toBeGreaterThan(0)->and(config('salon.fondo'))->toBeGreaterThan(0);

    foreach ([1, 2] as $piso) {
        $escalera = config("salon.pisos.$piso.escalera");

        expect($escalera)->toHaveKeys(['x', 'z', 'ancho', 'largo'])
            ->and($escalera['x'] + $escalera['ancho'])->toBeLessThanOrEqual(config('salon.ancho'))
            ->and($escalera['z'] + $escalera['largo'])->toBeLessThanOrEqual(config('salon.fondo'));
    }
});

it('keeps quotes and angle brackets in a shift name intact inside data-config', function () {
    $nombre = 'Turno "gourmet" <b>& \'cena\'';
    $turno = Turno::factory()->create(['nombre' => $nombre, 'hora_inicio' => '17:10:00', 'hora_fin' => '18:40:00']);

    $respuesta = $this->actingAs($this->cliente)->get('/reservar');
    $configuracion = ($this->configuracionDe)($respuesta);

    // Ida y vuelta exacta, y el HTML no trae la etiqueta suelta.
    expect(collect($configuracion['turnos'])->firstWhere('id', $turno->id)['nombre'])->toBe($nombre);
    $respuesta->assertDontSee('<b>& ', false);
});

it('reports the server clock so shifts that already started can be turned off', function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-11 21:45', 'America/Lima'));

    $configuracion = ($this->configuracionDe)($this->actingAs($this->cliente)->get('/reservar'));

    expect($configuracion['hora_actual'])->toBe('21:45')->and($configuracion['fecha_minima'])->toBe('2027-01-11');
});

it('links to the reserve page from the public layout too', function () {
    $this->actingAs($this->cliente)->get(route('menu'))->assertSee(route('reservar'), false);
});
