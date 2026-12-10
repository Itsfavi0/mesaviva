<?php

use App\Models\Mesa;
use App\Models\Reserva;
use App\Models\Turno;
use App\Models\User;
use Carbon\CarbonImmutable;

// Buscar a un cliente por su nombre en «Mesas de hoy»: cuando llega, el personal escribe su nombre y encuentra su
// reserva (mesa, piso, turno y estado) con el botón de sentarlo, sin recorrer los pisos y los turnos.
// «Hoy» de estas pruebas: domingo 10 de enero de 2027, 19:30 (hora de Lima).
beforeEach(function () {
    $this->seed();
    $this->travelTo(CarbonImmutable::parse('2027-01-10 19:30', 'America/Lima'));

    Turno::query()->delete();
    [$this->cena1, $this->cena2] = collect([['19:00:00', '20:30:00'], ['20:30:00', '22:00:00']])
        ->map(fn (array $h) => Turno::factory()->create(['hora_inicio' => $h[0], 'hora_fin' => $h[1]]))->all();

    $this->personal = User::factory()->personal()->create();
    $this->cliente = User::factory()->cliente()->create();
    $this->ana = User::factory()->cliente()->create(['name' => 'Ana Quispe']);
    $this->bruno = User::factory()->cliente()->create(['name' => 'Bruno Salas']);

    // Solo la sección de resultados: el resto de la pantalla (las tarjetas de las mesas) también nombra a los clientes.
    $this->resultados = function (string $consulta): string {
        $html = $this->actingAs($this->personal)->get('/mesas?'.$consulta)->assertOk()->getContent();

        return preg_match('#<section[^>]*aria-labelledby="titulo-resultados".*?</section>#s', $html, $coincidencia) ? $coincidencia[0] : '';
    };

    $this->mesa = fn (int $numero, int $piso = 1) => Mesa::factory()->create(['numero' => $numero, 'capacidad' => 4, 'piso' => $piso]);
    $this->reserva = fn (User $cliente, Mesa $mesa, ?Turno $turno = null, ?string $estado = null, string $fecha = '2027-01-10') => ($estado === null ? Reserva::factory() : Reserva::factory()->{$estado}())->create([
        'user_id' => $cliente->id, 'mesa_id' => $mesa->id, 'turno_id' => ($turno ?? $this->cena1)->id, 'fecha_reserva' => $fecha, 'personas' => 4,
    ]);
});

it('finds a client by name and shows where and when to seat them', function () {
    $reserva = ($this->reserva)($this->ana, ($this->mesa)(7, 2));
    ($this->reserva)($this->bruno, ($this->mesa)(3));

    $resultados = ($this->resultados)('buscar=ana');

    expect($resultados)->toContain('Ana Quispe')
        ->toContain('Mesa 7')
        ->toContain('Piso 2')
        ->toContain('19:00')
        ->toContain("/reservas/{$reserva->id}/sentar")
        ->not->toContain('Bruno Salas');
});

it('ignores case, accents and a part of the name', function (string $busqueda) {
    ($this->reserva)($this->ana, ($this->mesa)(1));

    expect(($this->resultados)('buscar='.urlencode($busqueda)))->toContain('Ana Quispe');
})->with(['mayúsculas' => 'ANA', 'apellido' => 'quispe', 'una parte' => 'qui', 'con tilde' => 'aná', 'con espacios' => '  ana  ']);

it('lists every reservation of the day of that client, in order of shift', function () {
    ($this->reserva)($this->ana, ($this->mesa)(5), $this->cena2);
    ($this->reserva)($this->ana, ($this->mesa)(2), $this->cena1);

    $html = ($this->resultados)('buscar=ana');

    expect(strpos($html, 'Mesa 2'))->toBeLessThan(strpos($html, 'Mesa 5'));
});

it('only shows reservations of today that are still alive', function () {
    ($this->reserva)($this->ana, ($this->mesa)(1), $this->cena1, null, '2027-01-11');       // mañana
    ($this->reserva)($this->ana, ($this->mesa)(2), $this->cena1, 'cancelada');              // cancelada
    ($this->reserva)($this->ana, ($this->mesa)(3), $this->cena2, 'noPresentado');           // no se presentó

    expect(($this->resultados)('buscar=ana'))->toContain('No hay reservas de hoy')
        ->not->toContain('Mesa 1')
        ->not->toContain('Mesa 2')
        ->not->toContain('Mesa 3');
});

it('says so when nobody matches', function () {
    ($this->reserva)($this->ana, ($this->mesa)(1));

    $this->actingAs($this->personal)->get('/mesas?buscar=zzzz')->assertOk()
        ->assertSee('No hay reservas de hoy a nombre de')
        ->assertSee('zzzz');
});

it('asks for at least two letters instead of listing everybody', function () {
    ($this->reserva)($this->ana, ($this->mesa)(1));

    $this->actingAs($this->personal)->get('/mesas?buscar=a')->assertOk()->assertSee('al menos 2 letras');

    // No hay sección de resultados: con una sola letra no se lista a nadie.
    expect(($this->resultados)('buscar=a'))->toBe('');
});

it('does not treat % or _ as wildcards', function (string $busqueda) {
    ($this->reserva)($this->ana, ($this->mesa)(1));

    expect(($this->resultados)('buscar='.urlencode($busqueda)))->not->toContain('Ana Quispe');
})->with(['porcentaje' => '%%', 'guion bajo' => '__', 'mezcla' => 'a%a']);

it('does not break with an array or a very long search', function (string $consulta) {
    $this->actingAs($this->personal)->get('/mesas?'.$consulta)->assertOk();
})->with(['arreglo' => 'buscar[]=ana', 'largo' => 'buscar='.'x'.str_repeat('y', 500)]);

it('shows a name with HTML as plain text, and the search too', function () {
    $raro = User::factory()->cliente()->create(['name' => '<b>Zeta</b> Peña']);
    ($this->reserva)($raro, ($this->mesa)(1));

    $this->actingAs($this->personal)->get('/mesas?buscar='.urlencode('<b>Zeta'))->assertOk()
        ->assertDontSee('<b>Zeta</b>', false)
        ->assertSee('&lt;b&gt;Zeta&lt;/b&gt;', false);

    $this->actingAs($this->personal)->get('/mesas?buscar='.urlencode('<script>alert(1)</script>'))->assertOk()
        ->assertDontSee('<script>alert(1)</script>', false);
});

it('seats the client from the result and comes back to the same search', function () {
    $reserva = ($this->reserva)($this->ana, ($this->mesa)(4));

    $this->actingAs($this->personal)->patch("/reservas/{$reserva->id}/sentar", ['buscar' => 'ana', 'turno_id' => $this->cena1->id])
        ->assertRedirect(route('mesas.index', ['buscar' => 'ana', 'turno_id' => $this->cena1->id]))
        ->assertSessionHas('status');

    expect($reserva->fresh()->estado->codigo)->toBe('sentada');
});

it('still goes back to the plain screen when no search is sent', function () {
    $reserva = ($this->reserva)($this->ana, ($this->mesa)(4));

    $this->actingAs($this->personal)->patch("/reservas/{$reserva->id}/sentar")->assertRedirect(route('mesas.index'));
});

it('ignores a strange value sent to come back', function () {
    $reserva = ($this->reserva)($this->ana, ($this->mesa)(4));

    $this->actingAs($this->personal)->patch("/reservas/{$reserva->id}/sentar", ['buscar' => ['x'], 'turno_id' => 'otro'])
        ->assertRedirect(route('mesas.index'));
});

it('offers to finish the visit of a seated client found by name', function () {
    config(['mesaviva.pedidos' => false]);
    $reserva = ($this->reserva)($this->ana, ($this->mesa)(4), null, 'sentada');

    expect(($this->resultados)('buscar=ana'))->toContain("/reservas/{$reserva->id}/terminar")
        ->toContain('Terminó')
        ->not->toContain("/reservas/{$reserva->id}/sentar");
});

it('does not let a client search the tables', function () {
    $this->actingAs($this->cliente)->get('/mesas?buscar=ana')->assertForbidden();
});

it('shows the search box on the plain screen too', function () {
    $this->actingAs($this->personal)->get('/mesas')->assertOk()
        ->assertSee('name="buscar"', false)
        ->assertSee('Buscar');
});

it('keeps the search and the shift when finishing a visit from the results', function () {
    config(['mesaviva.pedidos' => false]);
    $reserva = ($this->reserva)($this->ana, ($this->mesa)(4), null, 'sentada');

    $this->actingAs($this->personal)->patch("/reservas/{$reserva->id}/terminar", ['buscar' => 'ana', 'turno_id' => $this->cena1->id])
        ->assertRedirect(route('mesas.index', ['buscar' => 'ana', 'turno_id' => $this->cena1->id]));
});

it('answers JSON when finishing a visit: 200 for a seated one and 409 for one that is not', function () {
    config(['mesaviva.pedidos' => false]);
    $sentada = ($this->reserva)($this->ana, ($this->mesa)(4), null, 'sentada');
    $confirmada = ($this->reserva)($this->bruno, ($this->mesa)(5));

    $this->actingAs($this->personal)->patchJson("/reservas/{$sentada->id}/terminar")
        ->assertOk()->assertJsonPath('estado', 'completada');
    $this->actingAs($this->personal)->patchJson("/reservas/{$confirmada->id}/terminar")->assertStatus(409);
});

it('keeps the search when going to see the shift of a result', function () {
    ($this->reserva)($this->ana, ($this->mesa)(4));

    expect(($this->resultados)('buscar=ana'))->toContain('buscar=ana');
});

it('asks for confirmation before finishing a visit', function () {
    config(['mesaviva.pedidos' => false]);
    ($this->reserva)($this->ana, ($this->mesa)(4), null, 'sentada');

    $this->actingAs($this->personal)->get('/mesas?turno_id='.$this->cena1->id)->assertOk()->assertSee('confirm(', false);
    expect(($this->resultados)('buscar=ana'))->toContain('confirm(');
});

