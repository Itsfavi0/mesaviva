<?php

use App\Models\Categoria;
use App\Models\Plato;
use Database\Seeders\MenuSeeder;

beforeEach(function () {
    $this->seed();
});

it('seeds the full menu of 30 dishes in five categories', function () {
    expect(Plato::count())->toBe(30)
        ->and(Categoria::orderBy('orden')->pluck('nombre')->all())->toBe([
            'Entradas frías y tiraditos',
            'Entradas calientes y bocados',
            'Sopas, cremas y arroces',
            'Fondos de carnes y aves',
            'Postres',
        ])
        ->and(Categoria::has('platos')->count())->toBe(5)
        ->and(Plato::whereHas('categoria', fn ($q) => $q->where('nombre', 'Postres'))->count())->toBe(5);
});

it('gives each dish its own photo file', function () {
    $fotos = Plato::pluck('ruta_imagen');

    expect($fotos->unique()->count())->toBe(30);
});

it('gives every dish a price, a description, a photo and the right allergens', function () {
    foreach (Plato::with('alergenos')->get() as $plato) {
        expect((float) $plato->precio)->toBeGreaterThan(0)
            ->and($plato->descripcion)->not->toBeEmpty()
            ->and($plato->ruta_imagen)->toStartWith('images/menu/')
            ->and($plato->disponible)->toBeTrue();
    }

    $ceviche = Plato::where('nombre', 'Ceviche clásico de pesca del día')->firstOrFail();
    expect($ceviche->alergenos->pluck('nombre')->all())->toBe(['pescado']);
});

it('ships real WebP photos of at most 1200 px wide, committed in the repository', function () {
    foreach (Plato::all() as $plato) {
        $ruta = public_path($plato->ruta_imagen);

        expect(file_exists($ruta))->toBeTrue("falta la foto de {$plato->nombre}: {$plato->ruta_imagen}");

        [$ancho, , , ] = getimagesize($ruta);
        $mime = getimagesize($ruta)['mime'];

        // Renzo entregó JPEG con extensión .webP: aquí deben ser WebP de verdad y de 1200 px o menos.
        expect($mime)->toBe('image/webp', "{$plato->ruta_imagen} no es WebP real")
            ->and($ancho)->toBeLessThanOrEqual(1200)
            ->and(strtolower(pathinfo($ruta, PATHINFO_EXTENSION)))->toBe('webp')
            ->and(filesize($ruta))->toBeLessThan(120 * 1024);
    }
});

it('can be seeded again without duplicating anything', function () {
    $platos = Plato::count();
    $categorias = Categoria::count();

    $this->seed(MenuSeeder::class);
    $this->seed(MenuSeeder::class);

    expect(Plato::count())->toBe($platos)->and(Categoria::count())->toBe($categorias);
});

it('does not bring back what the administrator renamed', function () {
    Plato::where('nombre', 'Lomo saltado de res')->firstOrFail()->update(['nombre' => 'Lomo saltado']);
    Categoria::where('nombre', 'Postres')->firstOrFail()->update(['nombre' => 'Dulces']);
    $platos = Plato::count();
    $categorias = Categoria::count();

    $this->seed(MenuSeeder::class);

    expect(Plato::count())->toBe($platos)
        ->and(Categoria::count())->toBe($categorias)
        ->and(Plato::where('nombre', 'Lomo saltado de res')->exists())->toBeFalse()
        ->and(Categoria::where('nombre', 'Postres')->exists())->toBeFalse();
});

it('does not bring back a dish that the administrator deleted', function () {
    Plato::where('nombre', 'Suspiro a la limeña')->firstOrFail()->delete();

    $this->seed(MenuSeeder::class);

    expect(Plato::where('nombre', 'Suspiro a la limeña')->exists())->toBeFalse()
        ->and(Plato::withTrashed()->where('nombre', 'Suspiro a la limeña')->count())->toBe(1);
});
