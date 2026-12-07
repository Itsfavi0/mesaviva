<?php

use App\Models\Mesa;
use App\Models\Reserva;
use App\Models\User;

// La carta pública con carrito: solo lo ve quien puede pedir (un cliente sentado o el personal).
beforeEach(function () {
    $this->seed();

    $this->hoy = now()->toDateString();
    $this->cliente = User::factory()->cliente()->create(['name' => 'Ana Torres']);
    $this->mesa = Mesa::factory()->create(['numero' => 7]);
});

it('does not offer the cart to visitors', function () {
    $this->get('/menu')
        ->assertOk()
        ->assertDontSee('Enviar a la cocina')
        ->assertDontSee('data-carrito', false);
});

it('offers the cart to a client who is seated at their table', function () {
    Reserva::factory()->sentada()->create(['user_id' => $this->cliente->id, 'mesa_id' => $this->mesa->id, 'fecha_reserva' => $this->hoy]);

    $this->actingAs($this->cliente)->get('/menu')
        ->assertOk()
        ->assertSee('data-carrito', false)
        ->assertSee('Mesa 7')
        ->assertSee('Agregar')
        ->assertSee('Enviar a la cocina');
});

it('tells a client with a confirmed reservation that they can order once they are seated', function () {
    Reserva::factory()->create(['user_id' => $this->cliente->id, 'mesa_id' => $this->mesa->id, 'fecha_reserva' => $this->hoy]);

    $this->actingAs($this->cliente)->get('/menu')
        ->assertOk()
        ->assertSee('cuando te sienten')
        ->assertDontSee('Enviar a la cocina');
});

it('does not offer the cart to a client without a reservation for today', function () {
    Reserva::factory()->create(['user_id' => $this->cliente->id, 'mesa_id' => $this->mesa->id, 'fecha_reserva' => now()->addDays(3)->toDateString()]);

    $this->actingAs($this->cliente)->get('/menu')
        ->assertOk()
        ->assertDontSee('Enviar a la cocina')
        ->assertDontSee('cuando te sienten');
});

it('does not offer the cart because of the seated reservation of another person', function () {
    $otro = User::factory()->cliente()->create();
    Reserva::factory()->sentada()->create(['user_id' => $otro->id, 'mesa_id' => $this->mesa->id, 'fecha_reserva' => $this->hoy]);

    $this->actingAs($this->cliente)->get('/menu')->assertOk()->assertDontSee('Enviar a la cocina');
});

it('lets personal choose among the open reservations of today', function () {
    $personal = User::factory()->personal()->create();
    $otraMesa = Mesa::factory()->create(['numero' => 9]);
    $cerrada = Mesa::factory()->create(['numero' => 11]);

    Reserva::factory()->sentada()->create(['user_id' => $this->cliente->id, 'mesa_id' => $this->mesa->id, 'fecha_reserva' => $this->hoy]);
    Reserva::factory()->create(['user_id' => User::factory()->cliente()->create(['name' => 'Luis Pérez'])->id, 'mesa_id' => $otraMesa->id, 'fecha_reserva' => $this->hoy]);
    Reserva::factory()->cancelada()->create(['mesa_id' => $cerrada->id, 'fecha_reserva' => $this->hoy]);

    $this->actingAs($personal)->get('/menu')
        ->assertOk()
        ->assertSee('data-carrito', false)
        ->assertSee('Mesa 7 · Ana Torres')
        ->assertSee('Mesa 9 · Luis Pérez')
        ->assertDontSee('Mesa 11')
        ->assertSee('Enviar a la cocina');
});

it('tells personal when there is no open reservation to order for', function () {
    $personal = User::factory()->personal()->create();

    $this->actingAs($personal)->get('/menu')
        ->assertOk()
        ->assertSee('No hay reservas abiertas hoy')
        ->assertDontSee('Enviar a la cocina');
});

it('escapes names so a hostile name cannot break out of the page', function () {
    $personal = User::factory()->personal()->create();
    $hostil = User::factory()->cliente()->create(['name' => "</script><script>alert('x')</script>"]);
    Reserva::factory()->sentada()->create(['user_id' => $hostil->id, 'mesa_id' => $this->mesa->id, 'fecha_reserva' => $this->hoy]);

    $this->actingAs($personal)->get('/menu')
        ->assertOk()
        ->assertDontSee("<script>alert('x')</script>", false);
});

it('offers the cart for the latest seated reservation when a client has two today', function () {
    $almuerzo = Mesa::factory()->create(['numero' => 3]);
    Reserva::factory()->sentada()->create(['user_id' => $this->cliente->id, 'mesa_id' => $almuerzo->id, 'hora_llegada' => now()->subHours(6)]);
    Reserva::factory()->sentada()->create(['user_id' => $this->cliente->id, 'mesa_id' => $this->mesa->id, 'hora_llegada' => now()]);

    $this->actingAs($this->cliente)->get('/menu')
        ->assertOk()
        ->assertSee('Mesa 7')
        ->assertDontSee('Mesa 3');
});

it('does not offer the cart for a seated reservation of another day', function () {
    Reserva::factory()->sentada()->create(['user_id' => $this->cliente->id, 'mesa_id' => $this->mesa->id, 'fecha_reserva' => now()->subDay()->toDateString()]);

    $this->actingAs($this->cliente)->get('/menu')->assertOk()->assertDontSee('Enviar a la cocina');
});
