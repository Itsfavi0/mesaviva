<?php

use App\Models\User;
use Illuminate\Support\Facades\Route;

// Páginas de error con la marca (resources/views/errors): en español, con el menú de la marca y una salida clara.
// No muestran el mensaje técnico de la excepción ni la traza, y no dependen de la sesión (un 500 puede venir de ella).

beforeEach(function () {
    $this->seed();
    config(['app.debug' => false]);
});

it('shows the branded 404 page for an unknown address', function () {
    $this->get('/esta-pagina-no-existe')
        ->assertNotFound()
        ->assertSee('No encontramos esa página', false)
        ->assertSee('MesaViva', false)
        ->assertSee('Ir al inicio', false)
        ->assertDontSee('NotFoundHttpException', false);
});

it('shows the branded 403 page to someone without permission, without the technical message', function () {
    $cliente = User::factory()->cliente()->create();

    $this->actingAs($cliente)->get('/admin/local/mesas')
        ->assertForbidden()
        ->assertSee('No tienes permiso', false)
        ->assertSee('Ir al inicio', false)
        ->assertDontSee('This action is unauthorized', false);
});

it('shows the branded 500 page without leaking the error', function () {
    Route::get('/prueba-error-500', fn () => throw new RuntimeException('secreto-interno-del-servidor'));

    $this->get('/prueba-error-500')
        ->assertStatus(500)
        ->assertSee('Algo salió mal', false)
        ->assertSee('Ir al inicio', false)
        ->assertDontSee('secreto-interno-del-servidor', false);
});

it('has a branded page for an expired session, too many requests and maintenance', function (string $codigo, string $texto) {
    $this->view("errors.{$codigo}")
        ->assertSee($texto, false)
        ->assertSee('MesaViva', false)
        ->assertSee('Ir al inicio', false);
})->with([
    '419' => ['419', 'Tu sesión venció'],
    '429' => ['429', 'Demasiados intentos'],
    '503' => ['503', 'Volvemos en unos minutos'],
]);

it('keeps the status code of the response (the page is not a 200)', function () {
    $this->get('/otra-que-no-existe')->assertStatus(404);
});
