<?php

use App\Models\Mesa;
use App\Models\Reserva;
use App\Models\User;
use App\Models\Zona;
use Carbon\CarbonImmutable;

// «Hoy» de estas pruebas: domingo 10 de enero de 2027, 12:00 (hora de Lima).
beforeEach(function () {
    $this->seed();

    $this->travelTo(CarbonImmutable::parse('2027-01-10 12:00', 'America/Lima'));
});

it('sends visitors to the login page', function () {
    $this->get('/dashboard')->assertRedirect('/login');
});

it('greets the user by first name', function () {
    $cliente = User::factory()->cliente()->create(['name' => 'Ana Torres']);

    $this->actingAs($cliente)->get('/dashboard')
        ->assertOk()
        ->assertSee('Hola, Ana');
});

it('offers a client to book when there is no upcoming reservation', function () {
    $cliente = User::factory()->cliente()->create();

    $this->actingAs($cliente)->get('/dashboard')
        ->assertOk()
        ->assertSee('Todavía no tienes una reserva próxima')
        ->assertSee('Reservar una mesa')
        ->assertDontSee('Mesas de hoy')
        ->assertDontSee('Pedidos en cocina');
});

it('shows a client their next reservation', function () {
    $cliente = User::factory()->cliente()->create();
    $mesa = Mesa::factory()->create(['numero' => 7, 'zona_id' => Zona::firstOrCreate(['nombre' => 'Ventanal'])->id]);

    Reserva::factory()->create([
        'user_id' => $cliente->id,
        'mesa_id' => $mesa->id,
        'fecha_reserva' => '2027-01-12',
    ]);

    $this->actingAs($cliente)->get('/dashboard')
        ->assertOk()
        ->assertSee('Tu próxima reserva')
        ->assertSee('Mesa 7')
        ->assertSee('Ventanal')
        ->assertDontSee('Todavía no tienes una reserva próxima');
});

it('picks the soonest reservation and ignores cancelled and past ones', function () {
    $cliente = User::factory()->cliente()->create();
    $zona = Zona::firstOrCreate(['nombre' => 'Ventanal']);

    $lejana = Mesa::factory()->create(['numero' => 31, 'zona_id' => $zona->id]);
    $cercana = Mesa::factory()->create(['numero' => 32, 'zona_id' => $zona->id]);
    $cancelada = Mesa::factory()->create(['numero' => 33, 'zona_id' => $zona->id]);
    $pasada = Mesa::factory()->create(['numero' => 34, 'zona_id' => $zona->id]);

    Reserva::factory()->create(['user_id' => $cliente->id, 'mesa_id' => $lejana->id, 'fecha_reserva' => '2027-01-20']);
    Reserva::factory()->create(['user_id' => $cliente->id, 'mesa_id' => $cercana->id, 'fecha_reserva' => '2027-01-13']);
    Reserva::factory()->cancelada()->create(['user_id' => $cliente->id, 'mesa_id' => $cancelada->id, 'fecha_reserva' => '2027-01-11']);
    Reserva::factory()->create(['user_id' => $cliente->id, 'mesa_id' => $pasada->id, 'fecha_reserva' => '2027-01-05']);

    $this->actingAs($cliente)->get('/dashboard')
        ->assertOk()
        ->assertSee('Mesa 32')
        ->assertDontSee('Mesa 31')
        ->assertDontSee('Mesa 33')
        ->assertDontSee('Mesa 34');
});

it('does not show one client the reservation of another', function () {
    $cliente = User::factory()->cliente()->create();
    $otro = User::factory()->cliente()->create();
    $mesa = Mesa::factory()->create(['numero' => 41, 'zona_id' => Zona::firstOrCreate(['nombre' => 'Ventanal'])->id]);

    Reserva::factory()->create(['user_id' => $otro->id, 'mesa_id' => $mesa->id, 'fecha_reserva' => '2027-01-12']);

    $this->actingAs($cliente)->get('/dashboard')
        ->assertOk()
        ->assertDontSee('Mesa 41')
        ->assertSee('Todavía no tienes una reserva próxima');
});

it('gives personal the tables and kitchen shortcuts and not the admin ones', function () {
    $personal = User::factory()->personal()->create();

    $this->actingAs($personal)->get('/dashboard')
        ->assertOk()
        ->assertSee('Mesas de hoy')
        ->assertSee('Pedidos en cocina')
        ->assertDontSee('Administrar el menú')
        ->assertDontSee('Administrar el local');
});

it('gives the administrador every shortcut', function () {
    $admin = User::factory()->administrador()->create();

    $this->actingAs($admin)->get('/dashboard')
        ->assertOk()
        ->assertSee('Mesas de hoy')
        ->assertSee('Pedidos en cocina')
        ->assertSee('Administrar el menú')
        ->assertSee('Administrar el local');
});
