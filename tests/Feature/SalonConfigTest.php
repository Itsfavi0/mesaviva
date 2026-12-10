<?php

use App\Support\Losa;

// El contrato de config/salon.php: lo leen el plano 2D (Blade) y el mapa 3D (JavaScript) y las dos vistas dibujan lo mismo.
// Los valores salen del prototipo «Casa Alba» (centro del salón como origen), convertidos a la convención del proyecto.

const CLAVES_DE_DECORACION = ['columnas', 'lamparas', 'cuadros', 'apliques', 'jardineras', 'salon_privado'];

/** Todos los puntos (x, z) de la decoración de un piso, para comprobar que caen dentro del salón. */
function puntosDeDecoracion(array $deco): array
{
    $puntos = [];
    foreach (array_merge($deco['columnas'], $deco['jardineras']) as [$x, $z]) {
        $puntos[] = [$x, $z];
    }
    foreach ($deco['lamparas'] as $lampara) {
        $puntos[] = [$lampara['x'], $lampara['z']];
    }
    if ($deco['salon_privado']) {
        $p = $deco['salon_privado'];
        $puntos[] = [$p['x'], $p['z']];
        $puntos[] = [$p['x'] + $p['ancho'], $p['z'] + $p['largo']];
    }

    return $puntos;
}

it('gives each floor every decoration key', function () {
    foreach ([1, 2] as $piso) {
        foreach (CLAVES_DE_DECORACION as $clave) {
            expect(array_key_exists($clave, config("salon.pisos.{$piso}.decoracion")))->toBeTrue("al piso {$piso} le falta «{$clave}»");
        }
    }
});

it('keeps every decoration inside the hall', function () {
    $ancho = config('salon.ancho');
    $fondo = config('salon.fondo');

    foreach ([1, 2] as $piso) {
        $deco = config("salon.pisos.{$piso}.decoracion");

        foreach (puntosDeDecoracion($deco) as [$x, $z]) {
            expect($x)->toBeGreaterThanOrEqual(0)->toBeLessThanOrEqual($ancho)
                ->and($z)->toBeGreaterThanOrEqual(0)->toBeLessThanOrEqual($fondo);
        }

        // Lo que va pegado a una pared se mide a lo largo de ella: no puede pasar del largo de esa pared.
        foreach (array_merge($deco['cuadros'], $deco['apliques']) as $adorno) {
            $largo = in_array($adorno['pared'], ['arriba', 'abajo'], true) ? $ancho : $fondo;
            expect($adorno['pos'])->toBeGreaterThan(0)->toBeLessThan($largo);
        }
    }
});

it('hangs the chandeliers above the floor they belong to', function () {
    foreach ([1, 2] as $piso) {
        foreach (config("salon.pisos.{$piso}.decoracion.lamparas") as $lampara) {
            expect($lampara['alto'])->toBeGreaterThan(0)->toBeLessThan(config('salon.altura_entrepiso'))
                ->and($lampara['varilla'])->toBeGreaterThanOrEqual(0);
        }
    }

    expect(config('salon.pisos.1.decoracion.lamparas'))->not->toBeEmpty()
        ->and(config('salon.pisos.2.decoracion.lamparas'))->not->toBeEmpty();
});

it('puts the private room on the slab and away from the stairs', function () {
    $sala = config('salon.pisos.2.decoracion.salon_privado');
    $escalera = config('salon.pisos.2.escalera');

    expect($sala)->not->toBeNull()->and(config('salon.pisos.1.decoracion.salon_privado'))->toBeNull();

    foreach ([[0, 0], [1, 0], [0, 1], [1, 1]] as [$a, $b]) {
        expect(Losa::dentroDelContorno(config('salon.pisos.2.losa'), $sala['x'] + $a * $sala['ancho'], $sala['z'] + $b * $sala['largo']))->toBeTrue();
    }

    $seCruza = $sala['x'] < $escalera['x'] + $escalera['ancho'] && $sala['x'] + $sala['ancho'] > $escalera['x']
        && $sala['z'] < $escalera['z'] + $escalera['largo'] && $sala['z'] + $sala['largo'] > $escalera['z'];
    expect($seCruza)->toBeFalse();
});

it('places the columns under the edge of the mezzanine', function () {
    $borde = 12.4; // el lado del hueco de la losa del piso 2 (config('salon.pisos.2.losa'))
    $columnas = config('salon.pisos.1.decoracion.columnas');

    expect($columnas)->not->toBeEmpty()->and(config('salon.pisos.2.decoracion.columnas'))->toBe([]);

    foreach ($columnas as [$x, $z]) {
        expect(abs($z - $borde))->toBeLessThan(1.0);
    }
});

it('puts the planters behind the railing of the second floor, on the slab', function () {
    foreach (config('salon.pisos.2.decoracion.jardineras') as [$x, $z]) {
        expect(Losa::dentroDelContorno(config('salon.pisos.2.losa'), $x, $z))->toBeTrue();
    }

    expect(config('salon.pisos.1.decoracion.jardineras'))->toBe([]);
});

it('has the double height of the prototype', function () {
    expect(config('salon.altura_entrepiso'))->toBe(5.4);
});
