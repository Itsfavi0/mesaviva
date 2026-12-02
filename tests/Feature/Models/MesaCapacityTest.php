<?php

use App\Models\Mesa;

// Regla de Favio (2026-12-02): cada mesa admite grupos desde «capacidad menos 1» hasta su capacidad.
// Mesa de 2: 1 a 2. Mesa de 4: 3 a 4. Mesa de 6: 5 a 6. Mesa de 8: 7 a 8.

it('derives the minimum party size from the capacity', function (int $capacidad, int $minimo) {
    expect(Mesa::factory()->make(['capacidad' => $capacidad])->capacidadMinima())->toBe($minimo);
})->with([
    'mesa de 1' => [1, 1],
    'mesa de 2' => [2, 1],
    'mesa de 4' => [4, 3],
    'mesa de 6' => [6, 5],
    'mesa de 8' => [8, 7],
]);

it('admits only groups between the minimum and the capacity', function (int $capacidad, array $admitidos, array $rechazados) {
    $mesa = Mesa::factory()->make(['capacidad' => $capacidad]);

    foreach ($admitidos as $personas) {
        expect($mesa->admite($personas))->toBeTrue("la mesa de {$capacidad} debe admitir {$personas}");
    }

    foreach ($rechazados as $personas) {
        expect($mesa->admite($personas))->toBeFalse("la mesa de {$capacidad} no debe admitir {$personas}");
    }
})->with([
    'mesa de 2' => [2, [1, 2], [0, 3]],
    'mesa de 4' => [4, [3, 4], [0, 1, 2, 5]],
    'mesa de 6' => [6, [5, 6], [3, 4, 7]],
    'mesa de 8' => [8, [7, 8], [1, 6, 9]],
]);

it('gives every group size from 1 to 8 exactly one table size', function () {
    foreach (range(1, 8) as $personas) {
        $capacidades = collect([2, 4, 6, 8])
            ->filter(fn (int $capacidad) => Mesa::factory()->make(['capacidad' => $capacidad])->admite($personas));

        expect($capacidades)->toHaveCount(1, "el grupo de {$personas} debe tener una sola mesa");
    }
});
