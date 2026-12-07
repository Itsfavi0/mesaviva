<?php

use App\Support\GeometriaMesa;

// Las sillas del plano: una por persona que admite la mesa, alrededor del tablero.

it('draws one chair per person the table admits', function (string $forma, int $capacidad) {
    $sillas = GeometriaMesa::sillas($forma, 10.0, 10.0, $capacidad, 1.5, ['largo' => 1.5, 'ancho' => 0.7]);

    expect($sillas)->toHaveCount($capacidad);
})->with([
    'redonda de 2' => ['redonda', 2],
    'redonda de 4' => ['redonda', 4],
    'redonda de 6' => ['redonda', 6],
    'cuadrada de 4' => ['cuadrada', 4],
    'rectangular de 8' => ['rectangular', 8],
    'rectangular de 6' => ['rectangular', 6],
]);

it('puts the chairs outside the tabletop', function () {
    $lado = 1.56;
    $sillas = GeometriaMesa::sillas('redonda', 5.0, 7.0, 4, $lado, ['largo' => 1.5, 'ancho' => 0.7]);

    foreach ($sillas as $silla) {
        $distancia = hypot($silla['x'] - 5.0, $silla['z'] - 7.0);
        expect($distancia)->toBeGreaterThan($lado / 2);
    }
});

it('seats an eight-person rectangular table three per long side and one at each end', function () {
    $sillas = GeometriaMesa::sillas('rectangular', 16.5, 9.0, 8, 2.52, ['largo' => 1.5, 'ancho' => 0.7]);

    $arriba = array_filter($sillas, fn ($s) => $s['z'] < 9.0 && abs($s['x'] - 16.5) < 1.9);
    $abajo = array_filter($sillas, fn ($s) => $s['z'] > 9.0 && abs($s['x'] - 16.5) < 1.9);
    $extremos = array_filter($sillas, fn ($s) => abs($s['z'] - 9.0) < 0.01);

    expect($arriba)->toHaveCount(3)->and($abajo)->toHaveCount(3)->and($extremos)->toHaveCount(2);
});

it('scales the table size from the capacity', function () {
    expect(GeometriaMesa::lado(4, [4 => 1.3]))->toBe(1.3 * GeometriaMesa::ESCALA)
        ->and(GeometriaMesa::lado(99, []))->toBe(1.2 * GeometriaMesa::ESCALA);
});
