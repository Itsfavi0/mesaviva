<?php

use App\Models\DiaAtencion;
use App\Models\ListaEspera;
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

// ---------- Mapa 3D (T18) ----------

function puntoDentroDeLosa(array $losa, float $x, float $z): bool
{
    return \App\Support\Losa::dentroDelContorno($losa, $x, $z);
}

it('offers the 3D map and the table list on the reserve page', function () {
    $this->actingAs($this->cliente)
        ->get('/reservar')
        ->assertOk()
        ->assertSee('data-mapa3d', false)
        ->assertSee('data-vista="3d"', false)
        ->assertSee('data-vista="lista"', false)
        // La lista sigue en la página: es lo que queda si el navegador no tiene WebGL y la que usa el teclado.
        ->assertSee('data-lista', false)
        // El plano 2D se quitó (2026-12-11).
        ->assertDontSee('data-plano', false)
        ->assertDontSee('data-vista="2d"', false);
});

it('gives the 3D map the height of the second floor', function () {
    $configuracion = ($this->configuracionDe)($this->actingAs($this->cliente)->get('/reservar'));

    expect($configuracion['salon']['altura_entrepiso'])->toBeGreaterThan(2.5)->toBeLessThan(6);
});

it('keeps the second floor slab inside the hall and around the staircase', function () {
    $salon = config('salon');
    $losa = $salon['pisos'][2]['losa'];
    $escalera = $salon['pisos'][2]['escalera'];

    expect(count($losa))->toBeGreaterThanOrEqual(3);

    foreach ($losa as [$x, $z]) {
        expect($x)->toBeGreaterThanOrEqual(0)->toBeLessThanOrEqual($salon['ancho'])
            ->and($z)->toBeGreaterThanOrEqual(0)->toBeLessThanOrEqual($salon['fondo']);
    }

    // El hueco de la escalera se abre dentro de la losa: sus cuatro esquinas están dentro del contorno.
    foreach ([[0, 0], [1, 0], [0, 1], [1, 1]] as [$a, $b]) {
        expect(puntoDentroDeLosa($losa, $escalera['x'] + $a * $escalera['ancho'], $escalera['z'] + $b * $escalera['largo']))->toBeTrue();
    }
});

it('keeps every second floor table on the slab', function () {
    $losa = config('salon.pisos.2.losa');
    $mesas = [[3.0, 2.5], [7.5, 2.5], [12.0, 2.5], [22.0, 4.6], [3.0, 6.6], [7.5, 6.6], [12.0, 6.6], [15.8, 4.6]]; // las del plano de R4

    foreach ($mesas as [$x, $z]) {
        expect(puntoDentroDeLosa($losa, $x, $z))->toBeTrue();
    }
});

it('leaves the open hall out of the slab, so a table there is not on the second floor', function () {
    $losa = config('salon.pisos.2.losa');

    // La muesca de la losa (z entre 12.4 y 18, x lejos de los bordes) es el hueco sobre el salón principal.
    expect(puntoDentroDeLosa($losa, 10, 15))->toBeFalse()
        ->and(puntoDentroDeLosa($losa, 10, 6))->toBeTrue()
        ->and(\App\Support\Losa::admite(24.5, 11))->toBeFalse() // dentro de la escalera
        ->and(\App\Support\Losa::admite(12, 6))->toBeTrue();
});

it('offers the three floor buttons: both floors, floor 1 and floor 2', function () {
    $this->actingAs($this->cliente)
        ->get('/reservar')
        ->assertOk()
        ->assertSee('data-piso="ambos"', false)
        ->assertSee('data-piso="1"', false)
        ->assertSee('data-piso="2"', false)
        ->assertSee('Ambos pisos');
});

it('draws the decoration of the hall in the small plans of the home page', function () {
    // El plano 2D de /reservar se quitó (2026-12-11); la decoración sigue dibujándose en los planos pequeños del inicio.
    $this->get('/')
        ->assertOk()
        ->assertSee('plano-noche', false)
        ->assertSee('plano-columna', false)
        ->assertSee('plano-arana', false)
        ->assertSee('plano-cuadro', false)
        ->assertSee('plano-aplique', false)
        ->assertSee('plano-jardinera', false)
        ->assertSee('plano-cristal', false);
});

it('gives the page the photo of each zone that has one, and nothing for a zone without a photo', function () {
    \App\Models\Zona::firstOrCreate(['nombre' => 'Salón privado']); // las zonas del local ya vienen de las migraciones
    \App\Models\Zona::factory()->create(['nombre' => 'Rincón sin foto']);

    $configuracion = ($this->configuracionDe)($this->actingAs($this->cliente)->get('/reservar'));

    expect($configuracion['fotos_zonas'])->toHaveKey('Salón privado', '/images/zonas/salon-privado.webp')
        ->not->toHaveKey('Rincón sin foto');
});

it('ships a photo for every zone of the local', function () {
    foreach (['salon', 'ventanal', 'barra', 'mezzanine', 'salon-privado'] as $zona) {
        expect(public_path("images/zonas/{$zona}.webp"))->toBeFile();
    }
});

it('hands the client\'s live waitlist entries to the page', function () {
    $turno = Turno::factory()->create(['hora_inicio' => '19:00:00', 'hora_fin' => '20:30:00']);
    $espera = ListaEspera::factory()->avisada()->create(['user_id' => $this->cliente->id, 'turno_id' => $turno->id, 'fecha_reserva' => '2027-01-12', 'personas' => 4]);
    ListaEspera::factory()->create(['turno_id' => $turno->id, 'fecha_reserva' => '2027-01-12']); // de otro cliente

    $configuracion = ($this->configuracionDe)($this->actingAs($this->cliente)->get('/reservar'));

    expect($configuracion['esperas'])->toBe([[
        'id' => $espera->id,
        'fecha' => '2027-01-12',
        'turno_id' => $turno->id,
        'personas' => 4,
        'estado' => 'avisada',
    ]])->and($configuracion['urls']['lista_espera'])->toEndWith('/lista-espera');
});

it('leaves out waitlist entries of past dates and shifts that already started', function () {
    $turno = Turno::factory()->create(['hora_inicio' => '19:00:00', 'hora_fin' => '20:30:00']);
    $empezado = Turno::factory()->create(['hora_inicio' => '11:00:00', 'hora_fin' => '12:30:00']);

    // Hoy son las 12:00 del lunes 11: ayer ya pasó, el turno de las 11:00 de hoy ya empezó y una espera cancelada no cuenta.
    ListaEspera::factory()->create(['user_id' => $this->cliente->id, 'turno_id' => $turno->id, 'fecha_reserva' => '2027-01-10']);
    ListaEspera::factory()->create(['user_id' => $this->cliente->id, 'turno_id' => $empezado->id, 'fecha_reserva' => '2027-01-11']);
    ListaEspera::factory()->cancelada()->create(['user_id' => $this->cliente->id, 'turno_id' => $turno->id, 'fecha_reserva' => '2027-01-12']);

    $configuracion = ($this->configuracionDe)($this->actingAs($this->cliente)->get('/reservar'));

    expect($configuracion['esperas'])->toBe([]);
});

it('renders the waitlist zone, hidden until there is a full shift', function () {
    $this->actingAs($this->cliente)->get('/reservar')
        ->assertOk()
        ->assertSee('data-espera', false)
        ->assertSee('data-espera-unir', false)
        ->assertSee('data-espera-salir', false)
        ->assertSee('data-aviso="espera"', false);
});

it('announces changes in the waitlist text to screen readers', function () {
    // Al anotarse o salir, el botón que se pulsó se oculta: el cambio de texto es lo único que se entera un lector de pantalla.
    $this->actingAs($this->cliente)->get('/reservar')
        ->assertOk()
        ->assertSee('data-espera-texto role="status"', false);
});
