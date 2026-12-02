<?php

use App\Models\Alergeno;
use App\Models\Categoria;
use App\Models\ItemPedido;
use App\Models\Plato;
use App\Models\User;
use Database\Seeders\AlergenoSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    // Solo los alérgenos: el menú de demostración (MenuSeeder) no se carga, así cada prueba parte de un menú vacío.
    $this->seed(AlergenoSeeder::class);

    // Las fotos subidas van a un disco falso: las pruebas no ensucian public/images/menu.
    Storage::fake('menu');

    $this->admin = User::factory()->administrador()->create();
    $this->categoria = Categoria::factory()->create(['nombre' => 'Fondos', 'orden' => 4]);

    // Datos válidos de un plato; cada prueba cambia solo lo que le interesa.
    $this->datos = fn (array $cambios = []) => $cambios + [
        'categoria_id' => $this->categoria->id,
        'nombre' => 'Lomo saltado de res',
        'descripcion' => 'Res salteada al wok con cebolla, tomate y papas fritas.',
        'precio' => '62.50',
        'disponible' => '1',
    ];
});

it('creates a dish with price, photo and allergens', function () {
    $gluten = Alergeno::where('nombre', 'gluten')->firstOrFail();
    $soya = Alergeno::where('nombre', 'soya')->firstOrFail();

    $this->actingAs($this->admin)
        ->post(route('admin.menu.platos.store'), ($this->datos)([
            'imagen' => UploadedFile::fake()->image('lomo.jpg', 1200, 800),
            'alergenos' => [$gluten->id, $soya->id],
        ]))
        ->assertRedirect(route('admin.menu.index'))
        ->assertSessionHas('status');

    $plato = Plato::where('nombre', 'Lomo saltado de res')->firstOrFail();

    expect($plato->precio)->toBe('62.50')
        ->and($plato->categoria_id)->toBe($this->categoria->id)
        ->and($plato->disponible)->toBeTrue()
        ->and($plato->alergenos->pluck('nombre')->sort()->values()->all())->toBe(['gluten', 'soya'])
        ->and($plato->ruta_imagen)->toStartWith('images/menu/lomo-saltado-de-res-');

    Storage::disk('menu')->assertExists(basename($plato->ruta_imagen));
});

it('creates a dish without photo or allergens and marks it unavailable when the box is empty', function () {
    $datos = ($this->datos)();
    unset($datos['disponible']);

    $this->actingAs($this->admin)->post(route('admin.menu.platos.store'), $datos)->assertRedirect(route('admin.menu.index'));

    $plato = Plato::firstOrFail();

    expect($plato->ruta_imagen)->toBeNull()
        ->and($plato->disponible)->toBeFalse()
        ->and($plato->alergenos)->toHaveCount(0);
});

it('updates a dish, replaces the photo and syncs the allergens', function () {
    $plato = Plato::factory()->create(['categoria_id' => $this->categoria->id, 'precio' => 40, 'ruta_imagen' => 'images/menu/vieja.webp']);
    $plato->alergenos()->attach(Alergeno::where('nombre', 'gluten')->value('id'));
    $lacteos = Alergeno::where('nombre', 'lácteos')->firstOrFail();

    $this->actingAs($this->admin)
        ->put(route('admin.menu.platos.update', $plato), ($this->datos)([
            'nombre' => 'Lomo saltado premium',
            'precio' => '70',
            'imagen' => UploadedFile::fake()->image('nueva.png', 1000, 700),
            'alergenos' => [$lacteos->id],
        ]))
        ->assertRedirect(route('admin.menu.index'));

    $plato->refresh();

    expect($plato->nombre)->toBe('Lomo saltado premium')
        ->and($plato->precio)->toBe('70.00')
        ->and($plato->ruta_imagen)->not->toBe('images/menu/vieja.webp')
        ->and($plato->alergenos->pluck('nombre')->all())->toBe(['lácteos']);

    Storage::disk('menu')->assertExists(basename($plato->ruta_imagen));
});

it('keeps the current photo when an update sends no new one', function () {
    $plato = Plato::factory()->create(['categoria_id' => $this->categoria->id, 'ruta_imagen' => 'images/menu/actual.webp']);

    $this->actingAs($this->admin)->put(route('admin.menu.platos.update', $plato), ($this->datos)())->assertRedirect();

    expect($plato->fresh()->ruta_imagen)->toBe('images/menu/actual.webp');
});

it('soft deletes a dish without breaking old order items', function () {
    $plato = Plato::factory()->create(['categoria_id' => $this->categoria->id, 'precio' => 48]);
    $item = ItemPedido::factory()->create(['plato_id' => $plato->id, 'cantidad' => 2]);

    $this->actingAs($this->admin)
        ->delete(route('admin.menu.platos.destroy', $plato))
        ->assertRedirect(route('admin.menu.index'))
        ->assertSessionHas('status');

    $this->assertSoftDeleted($plato);

    $item = ItemPedido::findOrFail($item->id);
    expect($item->plato->is($plato))->toBeTrue()          // el plato «borrado» sigue visible para el ticket
        ->and($item->precio_unitario)->toBe('48.00')
        ->and($item->cantidad)->toBe(2);
});

it('writes the delete confirmation so that a name with quotes cannot break or inject code', function () {
    $categoria = Categoria::factory()->create(['nombre' => "Entradas d'Autor", 'orden' => 9]);
    Plato::factory()->create(['categoria_id' => $categoria->id, 'nombre' => "Pisco sour d'Autor"]);
    Plato::factory()->create(['categoria_id' => $categoria->id, 'nombre' => "x');alert(document.cookie);('"]);

    $html = $this->actingAs($this->admin)->get(route('admin.menu.index'))->assertOk()->getContent();

    // Cada «onsubmit» con confirm(...): ninguno debe llevar un apóstrofo sin escapar dentro de la cadena de JavaScript.
    preg_match_all('/onsubmit="return confirm\((.*?)\)"/s', $html, $coincidencias);

    expect($coincidencias[1])->not->toBeEmpty();

    foreach ($coincidencias[1] as $argumento) {
        $cadena = substr($argumento, 1, -1);   // lo de dentro de las comillas simples de JavaScript

        expect($argumento)->toStartWith("'")->toEndWith("'")
            ->and($cadena)->not->toContain("'")            // ningún apóstrofo sin escapar
            ->and($cadena)->not->toContain('&#039;')       // el HTML escapado de un apóstrofo vuelve a ser ' en el navegador
            ->and($cadena)->not->toContain('"');
    }

    // El apóstrofo viaja escrito como barra invertida + u0027 (JavaScript lo lee como un apóstrofo, el HTML no lo confunde).
    expect($html)->toContain(chr(92).'u0027');
});

it('forbids personal and cliente', function () {
    $plato = Plato::factory()->create(['categoria_id' => $this->categoria->id]);

    foreach ([User::factory()->personal()->create(), User::factory()->cliente()->create()] as $usuario) {
        $this->actingAs($usuario);

        $this->get(route('admin.menu.index'))->assertForbidden();
        $this->get(route('admin.menu.platos.create'))->assertForbidden();
        $this->post(route('admin.menu.platos.store'), ($this->datos)())->assertForbidden();
        $this->get(route('admin.menu.platos.edit', $plato))->assertForbidden();
        $this->put(route('admin.menu.platos.update', $plato), ($this->datos)())->assertForbidden();
        $this->delete(route('admin.menu.platos.destroy', $plato))->assertForbidden();
        $this->post(route('admin.menu.categorias.store'), ['nombre' => 'Intrusa', 'orden' => 9])->assertForbidden();
    }

    expect(Plato::count())->toBe(1)->and(Categoria::where('nombre', 'Intrusa')->exists())->toBeFalse();
});

it('redirects guests to the login page', function () {
    $this->get(route('admin.menu.index'))->assertRedirect(route('login'));
    $this->post(route('admin.menu.platos.store'), ($this->datos)())->assertRedirect(route('login'));
});

it('rejects invalid dish data', function () {
    $this->actingAs($this->admin);

    $this->post(route('admin.menu.platos.store'), [])->assertSessionHasErrors(['categoria_id', 'nombre', 'precio']);

    $this->post(route('admin.menu.platos.store'), ($this->datos)(['precio' => '-5']))->assertSessionHasErrors('precio');
    $this->post(route('admin.menu.platos.store'), ($this->datos)(['precio' => 'caro']))->assertSessionHasErrors('precio');
    $this->post(route('admin.menu.platos.store'), ($this->datos)(['precio' => '100000']))->assertSessionHasErrors('precio');
    $this->post(route('admin.menu.platos.store'), ($this->datos)(['categoria_id' => 999999]))->assertSessionHasErrors('categoria_id');
    $this->post(route('admin.menu.platos.store'), ($this->datos)(['alergenos' => [999999]]))->assertSessionHasErrors('alergenos.0');
    $this->post(route('admin.menu.platos.store'), ($this->datos)(['imagen' => UploadedFile::fake()->create('menu.pdf', 100, 'application/pdf')]))->assertSessionHasErrors('imagen');
    $this->post(route('admin.menu.platos.store'), ($this->datos)(['imagen' => UploadedFile::fake()->image('enorme.jpg')->size(5000)]))->assertSessionHasErrors('imagen');

    expect(Plato::count())->toBe(0);
});

it('lists the categories in order with their dishes and hides deleted ones', function () {
    $entradas = Categoria::factory()->create(['nombre' => 'Entradas', 'orden' => 1]);
    Plato::factory()->create(['categoria_id' => $entradas->id, 'nombre' => 'Ceviche clásico', 'precio' => 48]);
    Plato::factory()->create(['categoria_id' => $this->categoria->id, 'nombre' => 'Seco de cabrito', 'precio' => 66.5, 'disponible' => false]);
    Plato::factory()->create(['categoria_id' => $this->categoria->id, 'nombre' => 'Plato retirado'])->delete();

    $this->actingAs($this->admin)->get(route('admin.menu.index'))
        ->assertOk()
        ->assertSeeInOrder(['Entradas', 'Ceviche clásico', 'S/ 48.00', 'Fondos', 'Seco de cabrito', 'S/ 66.50', 'No disponible'])
        ->assertDontSee('Plato retirado');
});

it('shows the forms to create and edit a dish with the allergens to choose from', function () {
    $plato = Plato::factory()->create(['categoria_id' => $this->categoria->id, 'nombre' => 'Seco de cabrito']);

    $this->actingAs($this->admin)->get(route('admin.menu.platos.create'))
        ->assertOk()
        ->assertSee('Fondos')
        ->assertSee('mariscos');

    $this->actingAs($this->admin)->get(route('admin.menu.platos.edit', $plato))
        ->assertOk()
        ->assertSee('Seco de cabrito');
});

it('creates, renames and deletes categories', function () {
    $this->actingAs($this->admin);

    $this->post(route('admin.menu.categorias.store'), ['nombre' => 'Postres', 'orden' => 5])->assertRedirect(route('admin.menu.index'));
    $postres = Categoria::where('nombre', 'Postres')->firstOrFail();
    expect($postres->orden)->toBe(5);

    $this->put(route('admin.menu.categorias.update', $postres), ['nombre' => 'Dulces', 'orden' => 6])->assertRedirect(route('admin.menu.index'));
    expect($postres->fresh()->nombre)->toBe('Dulces');

    $this->delete(route('admin.menu.categorias.destroy', $postres))->assertRedirect(route('admin.menu.index'))->assertSessionHas('status');
    expect(Categoria::find($postres->id))->toBeNull();
});

it('rejects a repeated or empty category name', function () {
    $this->actingAs($this->admin);

    $this->post(route('admin.menu.categorias.store'), ['nombre' => 'Fondos', 'orden' => 1])->assertSessionHasErrors('nombre');
    $this->post(route('admin.menu.categorias.store'), ['nombre' => '', 'orden' => 1])->assertSessionHasErrors('nombre');
    $this->put(route('admin.menu.categorias.update', $this->categoria), ['nombre' => 'Fondos', 'orden' => 9])->assertSessionDoesntHaveErrors();
});

it('shows the error of renaming a category in its own form and not in the new category form', function () {
    $dulces = Categoria::factory()->create(['nombre' => 'Dulces', 'orden' => 8]);

    $this->actingAs($this->admin)
        ->from(route('admin.menu.index'))
        ->put(route('admin.menu.categorias.update', $dulces), ['nombre' => 'Fondos', 'orden' => 8])   // «Fondos» ya existe
        ->assertRedirect(route('admin.menu.index'))
        ->assertSessionHasErrorsIn('categoria'.$dulces->id, 'nombre')
        ->assertSessionDoesntHaveErrors('nombre');                                                  // el formulario «Nueva categoría» queda limpio

    expect($dulces->fresh()->nombre)->toBe('Dulces');
});

it('does not delete a category that has dishes, not even deleted ones, and says why', function () {
    Plato::factory()->create(['categoria_id' => $this->categoria->id])->delete();   // «borrado», pero la fila sigue y la clave foránea la protege

    $this->actingAs($this->admin)
        ->delete(route('admin.menu.categorias.destroy', $this->categoria))
        ->assertRedirect(route('admin.menu.index'))
        ->assertSessionHas('error');

    expect(Categoria::find($this->categoria->id))->not->toBeNull();
});
