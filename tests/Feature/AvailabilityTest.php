<?php

use App\Models\Mesa;
use App\Models\Reserva;
use App\Models\Turno;
use App\Models\User;
use App\Services\AvailabilityService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

const FECHA_DISPONIBILIDAD = '2027-01-11';

beforeEach(function () {
    $this->seed();
    $this->travelTo(CarbonImmutable::parse('2027-01-10 12:00', 'America/Lima')); // un día antes de FECHA_DISPONIBILIDAD

    // Los siete días abiertos: la disponibilidad rechaza un día cerrado, y lo que decida R1 para el seeder no debe romper estas pruebas.
    App\Models\DiaAtencion::query()->update(['abierto' => true]);

    $this->turno = Turno::orderBy('hora_inicio')->first();
    $this->otroTurno = Turno::orderBy('hora_inicio')->skip(1)->first();
    $this->cliente = User::factory()->cliente()->create();

    $this->mesa = fn (int $numero, int $capacidad = 4, array $extra = []) => Mesa::factory()->create(
        ['numero' => $numero, 'capacidad' => $capacidad] + $extra
    );

    // 'confirmada' es el estado por defecto de la factory; los demás son estados con nombre.
    $this->reservar = function (Mesa $mesa, string $estado = 'confirmada', array $extra = []) {
        $factory = Reserva::factory();

        if ($estado !== 'confirmada') {
            $factory = $factory->{$estado}();
        }

        return $factory->create(
            ['mesa_id' => $mesa->id, 'turno_id' => $this->turno->id, 'fecha_reserva' => FECHA_DISPONIBILIDAD] + $extra
        );
    };

    $this->consultar = fn (array $query = []) => $this->actingAs($this->cliente)->getJson('/reservas/disponibilidad?'.http_build_query(
        $query + ['fecha' => FECHA_DISPONIBILIDAD, 'turno_id' => $this->turno->id, 'personas' => 4]
    ));
});

it('returns the four states for a slot', function () {
    ($this->mesa)(1);
    ($this->reservar)(($this->mesa)(2), 'confirmada');
    ($this->reservar)(($this->mesa)(3), 'sentada');
    ($this->mesa)(4, 2);

    $respuesta = ($this->consultar)(['personas' => 4])->assertOk();

    expect(collect($respuesta->json())->pluck('estado', 'numero')->all())->toBe([
        1 => 'libre',
        2 => 'apartada',
        3 => 'ocupada',
        4 => 'no_cabe',
    ]);
});

it('returns JSON with the keys id, numero, zona, piso, capacidad, forma, pos_x, pos_z, estado', function () {
    $mesa = ($this->mesa)(1, 4, ['pos_x' => 3.5, 'pos_z' => 7.25, 'piso' => 2, 'forma' => 'rectangular']);

    $datos = ($this->consultar)()->assertOk()->json();

    expect($datos)->toHaveCount(1)
        ->and(array_keys($datos[0]))->toBe(['id', 'numero', 'zona', 'piso', 'capacidad', 'forma', 'pos_x', 'pos_z', 'estado'])
        ->and($datos[0]['id'])->toBe($mesa->id)
        ->and($datos[0]['zona'])->toBe($mesa->zona->nombre)
        ->and($datos[0]['piso'])->toBe(2)
        ->and($datos[0]['capacidad'])->toBe(4)
        ->and($datos[0]['forma'])->toBe('rectangular')
        ->and($datos[0]['pos_x'])->toBe(3.5)
        ->and($datos[0]['pos_z'])->toBe(7.25);
});

it('marks a table no_cabe when the group is too small or too big for it', function () {
    foreach ([2, 4, 6, 8] as $indice => $capacidad) {
        ($this->mesa)($indice + 1, $capacidad);
    }

    // Cada mesa admite de «capacidad menos 1» a su capacidad: un grupo de 3 solo encaja en la de 4.
    $estados = fn (int $personas) => collect(($this->consultar)(['personas' => $personas])->json())->pluck('estado', 'capacidad')->all();

    expect($estados(3))->toBe([2 => 'no_cabe', 4 => 'libre', 6 => 'no_cabe', 8 => 'no_cabe']);
    expect($estados(2))->toBe([2 => 'libre', 4 => 'no_cabe', 6 => 'no_cabe', 8 => 'no_cabe']);
    expect($estados(7))->toBe([2 => 'no_cabe', 4 => 'no_cabe', 6 => 'no_cabe', 8 => 'libre']);
});

it('gives no_cabe priority over a reservation', function () {
    ($this->reservar)(($this->mesa)(1, 2), 'sentada');

    $estado = ($this->consultar)(['personas' => 4])->json('0.estado');

    expect($estado)->toBe('no_cabe');
});

it('ignores cancelled and no show reservations', function () {
    ($this->reservar)(($this->mesa)(1), 'cancelada');
    ($this->reservar)(($this->mesa)(2), 'noPresentado');

    $estados = collect(($this->consultar)()->json())->pluck('estado')->all();

    expect($estados)->toBe(['libre', 'libre']);
});

it('counts a completed reservation as ocupada because it still blocks the slot', function () {
    ($this->reservar)(($this->mesa)(1), 'completada');

    expect(($this->consultar)()->json('0.estado'))->toBe('ocupada');
});

it('only looks at the chosen date and shift', function () {
    $mesa = ($this->mesa)(1);
    Reserva::factory()->create(['mesa_id' => $mesa->id, 'turno_id' => $this->otroTurno->id, 'fecha_reserva' => FECHA_DISPONIBILIDAD]);
    Reserva::factory()->create(['mesa_id' => $mesa->id, 'turno_id' => $this->turno->id, 'fecha_reserva' => '2027-01-12']);

    expect(($this->consultar)()->json('0.estado'))->toBe('libre');
    expect(($this->consultar)(['turno_id' => $this->otroTurno->id])->json('0.estado'))->toBe('apartada');
});

it('leaves out inactive tables and orders the rest by number', function () {
    ($this->mesa)(3);
    ($this->mesa)(1);
    ($this->mesa)(2, 4, ['activa' => false]);

    expect(collect(($this->consultar)()->json())->pluck('numero')->all())->toBe([1, 3]);
});

it('builds the list in the service as a Collection', function () {
    ($this->reservar)(($this->mesa)(1), 'sentada');

    $lista = (new AvailabilityService)->forSlot(CarbonImmutable::parse(FECHA_DISPONIBILIDAD), $this->turno, 4);

    expect($lista)->toBeInstanceOf(Collection::class)
        ->and($lista->first()['estado'])->toBe('ocupada');
});

it('requires login', function () {
    $this->getJson('/reservas/disponibilidad?fecha='.FECHA_DISPONIBILIDAD.'&turno_id='.$this->turno->id.'&personas=2')
        ->assertUnauthorized();
});

it('returns 422 for an inactive shift', function () {
    $inactivo = Turno::factory()->create(['activo' => false]);

    ($this->consultar)(['turno_id' => $inactivo->id])->assertUnprocessable()->assertJsonValidationErrors('turno_id');
});

it('returns 422 when the query is invalid', function () {
    ($this->consultar)(['fecha' => 'ayer'])->assertUnprocessable()->assertJsonValidationErrors('fecha');
    ($this->consultar)(['turno_id' => 999999])->assertUnprocessable()->assertJsonValidationErrors('turno_id');
    ($this->consultar)(['personas' => 0])->assertUnprocessable()->assertJsonValidationErrors('personas');
    ($this->consultar)(['personas' => 9])->assertUnprocessable()->assertJsonValidationErrors('personas');
});

it('rejects a day the restaurant is closed, so the map never paints free tables for it', function () {
    // 2027-01-11 es lunes (dia_semana = 1).
    App\Models\DiaAtencion::where('dia_semana', 1)->update(['abierto' => false]);
    ($this->mesa)(1);

    ($this->consultar)()
        ->assertUnprocessable()
        ->assertJsonValidationErrors('fecha')
        ->assertJsonPath('errors.fecha.0', 'El restaurante no atiende ese día.');

    // Otro día de la semana sigue funcionando.
    App\Models\DiaAtencion::where('dia_semana', 2)->update(['abierto' => true]);
    ($this->consultar)(['fecha' => '2027-01-12'])->assertOk();
});

it('treats a weekday with no row in dias_atencion as closed', function () {
    // Sin fila para el lunes, el restaurante no atiende: igual que al reservar (ReservationService).
    App\Models\DiaAtencion::where('dia_semana', 1)->delete();

    ($this->consultar)()->assertUnprocessable()->assertJsonValidationErrors('fecha');
});

it('reports the state of every table without a party size and never says no_cabe', function () {
    $pequena = ($this->mesa)(1, 2);
    $grande = ($this->mesa)(2, 8);
    ($this->reservar)($grande);

    $lista = (new AvailabilityService)->forSlot(CarbonImmutable::parse(FECHA_DISPONIBILIDAD), $this->turno, null);

    expect($lista->pluck('estado', 'numero')->all())->toBe([1 => 'libre', 2 => 'apartada']);
});

it('lists the next open days with their shifts, skipping closed days and the shifts that already ended', function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-07 21:00', 'America/Lima')); // jueves
    App\Models\DiaAtencion::where('dia_semana', 5)->update(['abierto' => false]); // viernes cerrado

    $servicios = (new AvailabilityService)->proximosServicios(CarbonImmutable::now(), 3);

    expect($servicios->map(fn ($servicio) => $servicio['fecha']->toDateString())->all())->toBe(['2027-01-07', '2027-01-09', '2027-01-10'])
        ->and($servicios->first()['turnos'])->toHaveCount(2)   // a las 21:00 el primer turno ya terminó
        ->and($servicios->last()['turnos'])->toHaveCount(3);
});

it('returns fewer days than asked when the restaurant is open on few of them', function () {
    App\Models\DiaAtencion::query()->update(['abierto' => false]);
    App\Models\DiaAtencion::where('dia_semana', 6)->update(['abierto' => true]); // solo los sábados

    $servicios = (new AvailabilityService)->proximosServicios(CarbonImmutable::parse('2027-01-07 12:00', 'America/Lima'), 10);

    // La ventana de reservas es de 30 días: caben 4 o 5 sábados, no 10.
    expect($servicios->count())->toBeBetween(4, 5)
        ->and($servicios->every(fn ($servicio) => $servicio['fecha']->dayOfWeek === 6))->toBeTrue();
});

it('keeps proximoServicio as the first of those days', function () {
    $ahora = CarbonImmutable::parse('2027-01-07 23:45', 'America/Lima');
    $servicio = new AvailabilityService;

    expect($servicio->proximoServicio($ahora)['fecha']->toDateString())->toBe('2027-01-08')
        ->and($servicio->proximoServicio($ahora)['fecha']->toDateString())->toBe($servicio->proximosServicios($ahora, 1)->first()['fecha']->toDateString());
});
