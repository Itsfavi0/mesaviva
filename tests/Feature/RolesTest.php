<?php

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

it('lets an administrador open /admin/menu and /cocina', function () {
    $admin = User::factory()->administrador()->create();

    $this->actingAs($admin)->get('/admin/menu')->assertOk();
    $this->actingAs($admin)->get('/cocina')->assertOk();
});
