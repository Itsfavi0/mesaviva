<?php

use Database\Seeders\ZonaSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->seed(ZonaSeeder::class);

    // Inserta una mesa directo en la base, para probar las restricciones sin pasar por el modelo.
    $this->insertarMesa = fn (array $datos = []) => DB::table('mesas')->insertGetId($datos + [
        'zona_id' => DB::table('zonas')->value('id'),
        'numero' => random_int(1, 60000),
        'capacidad' => 4,
        'pos_x' => 1.5,
        'pos_z' => 2.5,
        'forma' => 'redonda',
        'activa' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
});

it('puts a table on floor 1 by default', function () {
    $id = ($this->insertarMesa)();

    expect(DB::table('mesas')->where('id', $id)->value('piso'))->toBe(1);
});

it('accepts floors 1 and 2 and rejects any other floor', function () {
    ($this->insertarMesa)(['numero' => 1, 'piso' => 1]);
    ($this->insertarMesa)(['numero' => 2, 'piso' => 2]);

    expect(fn () => ($this->insertarMesa)(['numero' => 3, 'piso' => 0]))->toThrow(QueryException::class);
    expect(fn () => ($this->insertarMesa)(['numero' => 4, 'piso' => 3]))->toThrow(QueryException::class);
});

it('accepts the rectangular shape and still rejects other shapes', function () {
    foreach (['redonda', 'cuadrada', 'rectangular'] as $indice => $forma) {
        ($this->insertarMesa)(['numero' => 10 + $indice, 'forma' => $forma]);
    }

    expect(fn () => ($this->insertarMesa)(['numero' => 20, 'forma' => 'ovalada']))->toThrow(QueryException::class);
});

it('replaces the zones of the old design when seeding', function () {
    DB::table('zonas')->insert([['nombre' => 'interior'], ['nombre' => 'terraza']]);

    $this->seed(ZonaSeeder::class);

    expect(DB::table('zonas')->orderBy('id')->pluck('nombre')->all())
        ->toBe(['Salón', 'Ventanal', 'Barra', 'Mezzanine', 'Salón privado']);
});

it('keeps an old zone that still has tables', function () {
    $idViejo = DB::table('zonas')->insertGetId(['nombre' => 'ventana']);
    ($this->insertarMesa)(['zona_id' => $idViejo]);

    $this->seed(ZonaSeeder::class);

    expect(DB::table('zonas')->where('nombre', 'ventana')->exists())->toBeTrue();
});
