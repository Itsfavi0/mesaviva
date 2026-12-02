<?php

use App\Models\Rol;
use App\Models\User;
use Database\Seeders\RolSeeder;

beforeEach(function () {
    $this->seed(RolSeeder::class);
});

it('assigns the cliente role on registration', function () {
    $this->post('/register', [
        'name' => 'Ana Torres',
        'email' => 'ana@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $user = User::where('email', 'ana@example.com')->firstOrFail();

    expect($user->rol->codigo)->toBe('cliente');
});

it('returns 403 when a cliente opens /admin/menu', function () {
    $cliente = User::factory()->cliente()->create();

    $this->actingAs($cliente)->get('/admin/menu')->assertForbidden();
});

it('lets personal open /cocina', function () {
    $personal = User::factory()->personal()->create();

    $this->actingAs($personal)->get('/cocina')->assertOk();
});

it('returns 403 when personal opens /admin/menu', function () {
    $personal = User::factory()->personal()->create();

    $this->actingAs($personal)->get('/admin/menu')->assertForbidden();
});

it('returns 403 when a cliente opens /cocina', function () {
    $cliente = User::factory()->cliente()->create();

    $this->actingAs($cliente)->get('/cocina')->assertForbidden();
});

it('redirects guests to the login page on protected routes', function () {
    $this->get('/admin/menu')->assertRedirect(route('login'));
    $this->get('/cocina')->assertRedirect(route('login'));
});

it('ignores a rol_id sent in the registration form', function () {
    $administradorId = Rol::where('codigo', 'administrador')->value('id');

    $this->post('/register', [
        'name' => 'Intruso',
        'email' => 'intruso@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
        'rol_id' => $administradorId,
    ]);

    expect(User::where('email', 'intruso@example.com')->firstOrFail()->rol->codigo)->toBe('cliente');
});

it('lets an administrador open /admin/menu and /cocina', function () {
    $admin = User::factory()->administrador()->create();

    $this->actingAs($admin)->get('/admin/menu')->assertOk();
    $this->actingAs($admin)->get('/cocina')->assertOk();
});
