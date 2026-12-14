<?php

use App\Models\Mesa;
use App\Models\Plato;
use App\Models\Reserva;
use App\Models\User;
use App\Support\Losa;
use Database\Seeders\DemoSeeder;
use Database\Seeders\MesaSeeder;

// T21: las 19 mesas del local (plano de R4) y el seeder que deja el sistema listo para la demostración.
beforeEach(function () {
    $this->seed();
    $this->mesas = fn () => Mesa::with('zona')->orderBy('numero')->get();
});

it('does not put tables in the base seed, so tests start without any', function () {
    expect(Mesa::count())->toBe(0);
});

it('creates the 19 tables of the two floors', function () {
    $this->seed(MesaSeeder::class);

    $mesas = ($this->mesas)();

    expect($mesas)->toHaveCount(19)
        ->and($mesas->where('piso', 1))->toHaveCount(11)
        ->and($mesas->where('piso', 2))->toHaveCount(8)
        ->and($mesas->pluck('numero')->all())->toBe(range(1, 19))
        // 5 mesas de 2, 10 de 4, 2 de 6 y 2 de 8: 78 comensales.
        ->and($mesas->countBy('capacidad')->sortKeys()->all())->toBe([2 => 5, 4 => 10, 6 => 2, 8 => 2])
        ->and($mesas->sum('capacidad'))->toBe(78)
        ->and($mesas->every(fn (Mesa $mesa) => $mesa->activa))->toBeTrue();
});

it('gives each table a zone, a shape and a position inside the hall', function () {
    $this->seed(MesaSeeder::class);

    foreach (($this->mesas)() as $mesa) {
        expect($mesa->zona)->not->toBeNull()
            ->and($mesa->forma)->toBeIn(['redonda', 'rectangular'])
            ->and((float) $mesa->pos_x)->toBeGreaterThan(0)->toBeLessThan(config('salon.ancho'))
            ->and((float) $mesa->pos_z)->toBeGreaterThan(0)->toBeLessThan(config('salon.fondo'));
    }

    // Las mesas de 8 son las dos rectangulares: la del chef y la del salón privado.
    expect(($this->mesas)()->where('forma', 'rectangular')->pluck('numero')->all())->toBe([6, 15]);
});

it('puts every second floor table on the slab, not over the open hall or the staircase', function () {
    $this->seed(MesaSeeder::class);

    foreach (($this->mesas)()->where('piso', 2) as $mesa) {
        expect(Losa::admite((float) $mesa->pos_x, (float) $mesa->pos_z))->toBeTrue("la mesa {$mesa->numero} no cae sobre la losa");
    }
});

it('does not stack two tables of the same floor on top of each other', function () {
    $this->seed(MesaSeeder::class);

    $mesas = ($this->mesas)();

    foreach ($mesas as $a) {
        foreach ($mesas->where('piso', $a->piso)->where('numero', '>', $a->numero) as $b) {
            $distancia = hypot((float) $a->pos_x - (float) $b->pos_x, (float) $a->pos_z - (float) $b->pos_z);
            expect($distancia)->toBeGreaterThan(3.0, "las mesas {$a->numero} y {$b->numero} están a {$distancia} m");
        }
    }
});

it('can be run again without duplicating tables or undoing what the administrator changed', function () {
    $this->seed(MesaSeeder::class);

    // El administrador mueve la mesa 1 y la pasa a 6 personas.
    Mesa::where('numero', 1)->update(['capacidad' => 6, 'pos_x' => 12.0]);

    $this->seed(MesaSeeder::class);

    $mesa = Mesa::where('numero', 1)->firstOrFail();
    expect(Mesa::count())->toBe(19)
        ->and($mesa->capacidad)->toBe(6)
        ->and((float) $mesa->pos_x)->toBe(12.0);
});

it('does not bring back a table that the administrator deleted on purpose', function () {
    $this->seed(MesaSeeder::class);
    Mesa::where('numero', 7)->delete();

    $this->seed(MesaSeeder::class);

    expect(Mesa::count())->toBe(18)->and(Mesa::where('numero', 7)->exists())->toBeFalse();
});

it('leaves the system ready to demonstrate: tables, menu, shifts and one account per role', function () {
    $this->seed(DemoSeeder::class);

    expect(Mesa::count())->toBe(19)
        ->and(Plato::count())->toBe(30)
        ->and(User::where('email', 'admin@mesaviva.test')->firstOrFail()->tieneRol('administrador'))->toBeTrue()
        ->and(User::where('email', 'personal@mesaviva.test')->firstOrFail()->tieneRol('personal'))->toBeTrue()
        ->and(User::where('email', 'ana@mesaviva.test')->firstOrFail()->tieneRol('cliente'))->toBeTrue()
        // Los escenarios de las cuentas caen en mesas reales del local.
        ->and(Reserva::where('notas', 'DEMO')->count())->toBeGreaterThan(0);
});

it('can be run twice', function () {
    $this->seed(DemoSeeder::class);
    $reservas = Reserva::count();

    $this->seed(DemoSeeder::class);

    expect(Mesa::count())->toBe(19)
        // Las 6 cuentas con nombre, las 30 «cliente» de las reservas de relleno y las 19 «lleno» (una por mesa) del turno lleno de la lista de espera.
        ->and(User::where('email', 'like', '%@mesaviva.test')->where('email', 'not like', 'lleno%')->where('email', 'not like', 'cliente%')->count())->toBe(6)
        ->and(User::where('email', 'like', 'cliente%@mesaviva.test')->count())->toBe(30)
        ->and(User::where('email', 'like', 'lleno%@mesaviva.test')->count())->toBe(19)
        ->and(Reserva::count())->toBe($reservas);
});
