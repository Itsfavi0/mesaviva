<?php

use App\Models\Alergeno;
use App\Models\Categoria;
use App\Models\Plato;
use App\Models\User;
use Database\Seeders\AlergenoSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    // Solo los alérgenos: cada prueba arma su propio menú.
    $this->seed(AlergenoSeeder::class);

    $this->entradas = Categoria::factory()->create(['nombre' => 'Entradas', 'orden' => 1]);
    $this->fondos = Categoria::factory()->create(['nombre' => 'Fondos', 'orden' => 2]);

    $this->alergeno = fn (string $nombre) => Alergeno::where('nombre', $nombre)->firstOrFail();

    // Un plato de la carta, con los nombres de los alérgenos que contiene.
    $this->plato = function (Categoria $categoria, string $nombre, array $alergenos = [], array $extra = []) {
        $plato = Plato::factory()->create($extra + ['categoria_id' => $categoria->id, 'nombre' => $nombre]);
        $plato->alergenos()->attach(collect($alergenos)->map(fn ($a) => ($this->alergeno)($a)->id));

        return $plato;
    };
});

it('lists only available dishes, grouped by category in order', function () {
    ($this->plato)($this->fondos, 'Lomo saltado');
    ($this->plato)($this->entradas, 'Ceviche clásico');
    ($this->plato)($this->entradas, 'Tiradito agotado', [], ['disponible' => false]);
    ($this->plato)($this->entradas, 'Plato retirado')->delete();

    $this->get('/menu')
        ->assertOk()
        ->assertSeeInOrder(['Entradas', 'Ceviche clásico', 'Fondos', 'Lomo saltado'])
        ->assertDontSee('Tiradito agotado')
        ->assertDontSee('Plato retirado');
});

it('does not show a category that has no dishes to offer', function () {
    ($this->plato)($this->entradas, 'Ceviche clásico');
    ($this->plato)($this->fondos, 'Plato agotado', [], ['disponible' => false]);

    $this->get('/menu')->assertOk()->assertSee('Entradas')->assertDontSee('Fondos');
});

it('shows photo, price and allergens of each dish', function () {
    ($this->plato)($this->fondos, 'Lomo saltado', ['soya', 'gluten'], [
        'precio' => 62.5,
        'ruta_imagen' => 'images/menu/lomo-saltado-de-res.webp',
        'descripcion' => 'Lomo al wok con cebolla roja.',
    ]);

    $this->get('/menu')
        ->assertOk()
        ->assertSee('S/ 62.50')
        ->assertSee('Lomo al wok con cebolla roja.')
        ->assertSee('images/menu/lomo-saltado-de-res.webp')
        ->assertSee('alt="Foto de Lomo saltado"', false)
        ->assertSee('Contiene: gluten, soya');
});

it('hides the dishes that contain the selected allergen', function () {
    ($this->plato)($this->fondos, 'Lomo saltado', ['soya', 'gluten']);
    ($this->plato)($this->entradas, 'Ceviche clásico', ['pescado']);
    ($this->plato)($this->entradas, 'Anticuchos', []);

    $this->get('/menu?sin[]='.($this->alergeno)('gluten')->id)
        ->assertOk()
        ->assertSee('Ceviche clásico')
        ->assertSee('Anticuchos')
        ->assertDontSee('Lomo saltado');
});

it('hides the dishes that contain any of several selected allergens', function () {
    ($this->plato)($this->fondos, 'Lomo saltado', ['soya', 'gluten']);
    ($this->plato)($this->entradas, 'Ceviche clásico', ['pescado']);
    ($this->plato)($this->entradas, 'Anticuchos', []);

    $consulta = http_build_query(['sin' => [($this->alergeno)('gluten')->id, ($this->alergeno)('pescado')->id]]);

    $this->get('/menu?'.$consulta)
        ->assertOk()
        ->assertSee('Anticuchos')
        ->assertDontSee('Lomo saltado')
        ->assertDontSee('Ceviche clásico');
});

it('keeps the chosen allergens checked and summarizes the filter', function () {
    ($this->plato)($this->entradas, 'Anticuchos');
    $gluten = ($this->alergeno)('gluten');

    $this->get('/menu?sin[]='.$gluten->id)
        ->assertOk()
        ->assertSee('value="'.$gluten->id.'" checked', false)
        ->assertSee('Sin: gluten')
        ->assertSee('Quitar filtros');

    $this->get('/menu')->assertOk()->assertDontSee('Quitar filtros');
});

it('hides a whole category when the filter leaves it without dishes', function () {
    ($this->plato)($this->fondos, 'Lomo saltado', ['gluten']);
    ($this->plato)($this->entradas, 'Anticuchos');

    $this->get('/menu?sin[]='.($this->alergeno)('gluten')->id)
        ->assertSee('Entradas')
        ->assertDontSee('Fondos');
});

it('says so when no dish matches the filter or the menu is empty', function () {
    $this->get('/menu')->assertOk()->assertSee('Todavía no hay platos en la carta');

    ($this->plato)($this->fondos, 'Lomo saltado', ['gluten']);

    $this->get('/menu?sin[]='.($this->alergeno)('gluten')->id)
        ->assertOk()
        ->assertSee('Ningún plato cumple con lo que elegiste')
        ->assertDontSee('Todavía no hay platos en la carta');
});

it('ignores values of the filter that are not allergen ids', function () {
    ($this->plato)($this->entradas, 'Anticuchos');

    $this->get('/menu?sin[]=abc&sin[]=999999&sin[]=-3')
        ->assertOk()
        ->assertSee('Anticuchos');
});

it('does not fail with a filter that is not a flat list of numbers', function () {
    ($this->plato)($this->entradas, 'Anticuchos');

    // Un arreglo dentro del arreglo, una cadena en vez de lista y muchísimos valores: ninguno debe dar error 500.
    $this->get('/menu?sin[0][]=1')->assertOk()->assertSee('Anticuchos');
    $this->get('/menu?sin=abc')->assertOk()->assertSee('Anticuchos');
    $this->get('/menu?'.http_build_query(['sin' => range(1, 800)]))->assertOk()->assertSee('Anticuchos');
});

it('only counts the allergens that exist as a filter', function () {
    ($this->plato)($this->entradas, 'Anticuchos');

    $this->get('/menu?sin[]=999999')->assertOk()->assertDontSee('Quitar filtros');
});

it('is open to guests and to every role', function () {
    ($this->plato)($this->entradas, 'Anticuchos');

    $this->get('/menu')->assertOk()->assertSee('Iniciar sesión');

    foreach ([User::factory()->cliente(), User::factory()->personal(), User::factory()->administrador()] as $fabrica) {
        $this->actingAs($fabrica->create())->get('/menu')->assertOk()->assertSee('Anticuchos');
    }
});

it('does not run a query for each dish', function () {
    foreach (range(1, 12) as $n) {
        ($this->plato)($n % 2 ? $this->entradas : $this->fondos, "Plato {$n}", ['gluten', 'soya']);
    }

    DB::enableQueryLog();
    $this->get('/menu?sin[]='.($this->alergeno)('pescado')->id)->assertOk();
    $consultas = count(DB::getQueryLog());
    DB::disableQueryLog();

    // Categorías, platos (con el filtro), alérgenos de los platos y la lista de alérgenos: pocas, sin importar cuántos platos haya.
    expect($consultas)->toBeLessThanOrEqual(6);
});
