<?php

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->seed();
});

it('seeds the three roles', function () {
    expect(DB::table('roles')->orderBy('id')->pluck('codigo')->all())
        ->toBe(['cliente', 'personal', 'administrador']);
});

it('seeds 3 provisional shifts of 90 minutes', function () {
    $turnos = DB::table('turnos')->orderBy('hora_inicio')->get();

    expect($turnos)->toHaveCount(3);

    foreach ($turnos as $turno) {
        $minutos = Carbon::parse($turno->hora_inicio)->diffInMinutes(Carbon::parse($turno->hora_fin));
        expect((int) $minutos)->toBe(90);
        expect((bool) $turno->activo)->toBeTrue();
    }
});

it('seeds shifts that do not overlap', function () {
    $turnos = DB::table('turnos')->orderBy('hora_inicio')->get()->values();

    foreach ($turnos as $i => $turno) {
        if ($i === 0) {
            continue;
        }

        expect($turno->hora_inicio >= $turnos[$i - 1]->hora_fin)->toBeTrue();
    }
});

it('seeds 7 business days', function () {
    expect(DB::table('dias_atencion')->orderBy('dia_semana')->pluck('dia_semana')->map(fn ($d) => (int) $d)->all())
        ->toBe([0, 1, 2, 3, 4, 5, 6]);
});

it('seeds the reservation statuses with their codes', function () {
    expect(DB::table('estados_reserva')->orderBy('id')->pluck('codigo')->all())
        ->toBe(['confirmada', 'sentada', 'completada', 'cancelada', 'no_presentado']);
});

it('seeds the order statuses with their codes', function () {
    expect(DB::table('estados_pedido')->orderBy('id')->pluck('codigo')->all())
        ->toBe(['recibido', 'preparando', 'listo', 'entregado']);
});

it('seeds the payment methods', function () {
    expect(DB::table('metodos_pago')->orderBy('id')->pluck('codigo')->all())
        ->toBe(['efectivo', 'tarjeta', 'billetera']);
});

it('does not overwrite the shifts or the business days the administrator changed when seeding again', function () {
    // El administrador mueve y renombra el primer turno, y cierra los lunes (T13).
    DB::table('turnos')->where('nombre', 'Primer turno')->update(['nombre' => 'Cena temprana', 'hora_inicio' => '18:30:00', 'hora_fin' => '20:00:00', 'activo' => false]);
    DB::table('dias_atencion')->where('dia_semana', 1)->update(['abierto' => false]);

    $this->seed(Database\Seeders\TurnoSeeder::class);
    $this->seed(Database\Seeders\DiaAtencionSeeder::class);

    expect(DB::table('turnos')->count())->toBe(3)                                            // no se creó un «Primer turno» duplicado
        ->and(DB::table('turnos')->where('nombre', 'Cena temprana')->value('hora_inicio'))->toBe('18:30:00')
        ->and((bool) DB::table('turnos')->where('nombre', 'Cena temprana')->value('activo'))->toBeFalse()
        ->and((bool) DB::table('dias_atencion')->where('dia_semana', 1)->value('abierto'))->toBeFalse()
        ->and(DB::table('dias_atencion')->count())->toBe(7);
});

it('seeds the zones', function () {
    expect(DB::table('zonas')->orderBy('id')->pluck('nombre')->all())
        ->toBe(['Salón', 'Ventanal', 'Barra', 'Mezzanine', 'Salón privado']);
});

it('seeds the common allergens', function () {
    expect(DB::table('alergenos')->orderBy('id')->pluck('nombre')->all())
        ->toBe(['maní', 'frutos secos', 'gluten', 'lácteos', 'huevo', 'pescado', 'mariscos', 'soya']);
});

it('rejects a weekday outside 0 to 6', function () {
    expect(fn () => DB::table('dias_atencion')->insert(['dia_semana' => 7, 'abierto' => true]))
        ->toThrow(\Illuminate\Database\QueryException::class);
});

it('can be seeded twice without duplicating rows', function () {
    $this->seed();

    expect(DB::table('roles')->count())->toBe(3)
        ->and(DB::table('turnos')->count())->toBe(3)
        ->and(DB::table('dias_atencion')->count())->toBe(7);
});
