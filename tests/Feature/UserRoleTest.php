<?php

use App\Models\User;

it('tells which role a user has', function () {
    $this->seed();

    $cliente = User::factory()->cliente()->create();
    $personal = User::factory()->personal()->create();
    $admin = User::factory()->administrador()->create();

    expect($cliente->tieneRol('cliente'))->toBeTrue()
        ->and($cliente->tieneRol('personal', 'administrador'))->toBeFalse()
        ->and($personal->tieneRol('personal', 'administrador'))->toBeTrue()
        ->and($admin->tieneRol('administrador'))->toBeTrue()
        ->and($admin->tieneRol('cliente'))->toBeFalse()
        ->and($admin->esAdministrador())->toBeTrue()
        ->and($cliente->esAdministrador())->toBeFalse();
});
