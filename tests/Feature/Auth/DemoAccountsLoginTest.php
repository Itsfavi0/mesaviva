<?php

use App\Models\User;

// El recuadro «Cuentas de prueba» del inicio de sesión (para quien evalúa el sistema). Solo aparece donde las cuentas de
// demostración EXISTEN (las crea UsuariosDemoSeeder, que se niega a correr en producción), nunca en producción, y se
// puede apagar con MOSTRAR_CUENTAS_DEMO=false. La clave es la de UsuariosDemoSeeder::CLAVE.

function cuentaDemo(string $nombre): User
{
    return User::factory()->create(['email' => "{$nombre}@mesaviva.test"]);
}

it('lists the demo accounts that exist on the login screen, with the shared password', function () {
    cuentaDemo('admin');
    cuentaDemo('luis');

    $this->get('/login')
        ->assertOk()
        ->assertSee('Cuentas de prueba', false)
        ->assertSee('admin@mesaviva.test', false)
        ->assertSee('luis@mesaviva.test', false)
        ->assertSee('mesaviva-demo', false)
        // Va en un panel aparte al costado del formulario (debajo solo en pantallas pequeñas), no dentro de la tarjeta de entrar.
        ->assertSee('<aside', false)
        ->assertSee('data-panel-lateral', false);
});

it('lists only the demo accounts that really exist', function () {
    cuentaDemo('luis');

    $this->get('/login')
        ->assertSee('luis@mesaviva.test', false)
        ->assertDontSee('admin@mesaviva.test', false)
        ->assertDontSee('carla@mesaviva.test', false);
});

it('shows no demo box when no demo account exists', function () {
    $this->get('/login')
        ->assertOk()
        ->assertDontSee('Cuentas de prueba', false)
        ->assertDontSee('mesaviva-demo', false);
});

it('never shows the demo box in production, even if the accounts exist', function () {
    cuentaDemo('admin');
    app()->detectEnvironment(fn () => 'production');

    $this->get('/login')
        ->assertOk()
        ->assertDontSee('Cuentas de prueba', false)
        ->assertDontSee('admin@mesaviva.test', false)
        ->assertDontSee('mesaviva-demo', false);
});

it('can be turned off with the MOSTRAR_CUENTAS_DEMO setting', function () {
    cuentaDemo('admin');
    config(['mesaviva.mostrar_cuentas_demo' => false]);

    $this->get('/login')
        ->assertOk()
        ->assertDontSee('Cuentas de prueba', false)
        ->assertDontSee('mesaviva-demo', false);
});

it('lets someone sign in with a listed account and the shown password', function () {
    // El seeder guarda la clave con hash: lo que el recuadro muestra tiene que ser la clave real de esas cuentas.
    $this->seed();
    $this->seed(Database\Seeders\UsuariosDemoSeeder::class);

    $this->post('/login', ['email' => 'luis@mesaviva.test', 'password' => Database\Seeders\UsuariosDemoSeeder::CLAVE]);

    $this->assertAuthenticated();
});
