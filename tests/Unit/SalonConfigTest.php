<?php

// config/salon.php describe el edificio. El plano 2D (y después el 3D) lo dibujan tal cual,
// así que un número fuera del salón se vería como una pared o un mueble sueltos en el aire.

$salon = fn () => require __DIR__.'/../../config/salon.php';

it('describes decoration for both floors', function () use ($salon) {
    $config = $salon();

    foreach ([1, 2] as $piso) {
        expect($config['pisos'][$piso]['decoracion'])->toHaveKeys(['ventanas', 'puerta', 'barra', 'muebles', 'plantas', 'alfombra', 'baranda', 'rotulos']);
    }
});

it('keeps every decoration inside the hall', function () use ($salon) {
    $config = $salon();
    ['ancho' => $ancho, 'fondo' => $fondo] = $config;

    foreach ($config['pisos'] as $numero => $piso) {
        $deco = $piso['decoracion'];
        $dentro = fn (float $x, float $z) => $x >= 0 && $x <= $ancho && $z >= 0 && $z <= $fondo;

        foreach ($deco['plantas'] as [$x, $z]) {
            expect($dentro($x, $z))->toBeTrue("planta fuera del salón en el piso {$numero}");
        }
        foreach (array_filter([$deco['barra'], $deco['alfombra'], ...$deco['muebles']]) as $caja) {
            expect($dentro($caja['x'], $caja['z']))->toBeTrue("mueble fuera del salón en el piso {$numero}")
                ->and($dentro($caja['x'] + $caja['ancho'], $caja['z'] + $caja['largo']))->toBeTrue("mueble que se sale del salón en el piso {$numero}");
        }
        foreach ($deco['baranda'] as [$x, $z]) {
            expect($dentro($x, $z))->toBeTrue("baranda fuera del salón en el piso {$numero}");
        }
        foreach ($deco['rotulos'] as $rotulo) {
            expect($dentro($rotulo['x'], $rotulo['z']))->toBeTrue("rótulo fuera del salón en el piso {$numero}")
                ->and($rotulo['texto'])->not->toBeEmpty();
        }
    }
});

it('puts windows and the door on a real wall, with the start before the end', function () use ($salon) {
    $config = $salon();
    $largoDe = ['izquierda' => $config['fondo'], 'derecha' => $config['fondo'], 'arriba' => $config['ancho'], 'abajo' => $config['ancho']];

    foreach ($config['pisos'] as $numero => $piso) {
        $aberturas = $piso['decoracion']['ventanas'];
        if ($piso['decoracion']['puerta'] !== null) {
            $aberturas[] = $piso['decoracion']['puerta'];
        }

        foreach ($aberturas as $abertura) {
            expect($largoDe)->toHaveKey($abertura['pared'])
                ->and($abertura['desde'])->toBeLessThan($abertura['hasta'])
                ->and($abertura['desde'])->toBeGreaterThanOrEqual(0)
                ->and($abertura['hasta'])->toBeLessThanOrEqual($largoDe[$abertura['pared']]);
        }
    }
});

it('has the entrance door only on the ground floor', function () use ($salon) {
    $config = $salon();

    expect($config['pisos'][1]['decoracion']['puerta'])->not->toBeNull()
        ->and($config['pisos'][2]['decoracion']['puerta'])->toBeNull();
});
