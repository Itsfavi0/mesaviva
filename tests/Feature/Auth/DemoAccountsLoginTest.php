<?php

use App\Models\Reserva;
use App\Models\Turno;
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
        ->assertDontSee('Pasos a seguir', false)
        ->assertDontSee('mesaviva-demo', false);
});

it('never shows the demo box in production, even if the accounts exist', function () {
    cuentaDemo('admin');
    app()->detectEnvironment(fn () => 'production');

    $this->get('/login')
        ->assertOk()
        ->assertDontSee('Cuentas de prueba', false)
        ->assertDontSee('admin@mesaviva.test', false)
        ->assertDontSee('Pasos a seguir', false)
        ->assertDontSee('mesaviva-demo', false);
});

it('can be turned off with the MOSTRAR_CUENTAS_DEMO setting', function () {
    cuentaDemo('admin');
    config(['mesaviva.mostrar_cuentas_demo' => false]);

    $this->get('/login')
        ->assertOk()
        ->assertDontSee('Cuentas de prueba', false)
        ->assertDontSee('Pasos a seguir', false)
        ->assertDontSee('mesaviva-demo', false);
});

it('lets someone sign in with a listed account and the shown password', function () {
    // El seeder guarda la clave con hash: lo que el recuadro muestra tiene que ser la clave real de esas cuentas.
    $this->seed();
    $this->seed(Database\Seeders\UsuariosDemoSeeder::class);

    $this->post('/login', ['email' => 'luis@mesaviva.test', 'password' => Database\Seeders\UsuariosDemoSeeder::CLAVE]);

    $this->assertAuthenticated();
});

// «Pasos a seguir»: una guía numerada en la misma pantalla, junto a las cuentas, para quien evalúa el sistema sin conocerlo.

it('shows numbered steps to follow next to the demo accounts', function () {
    cuentaDemo('luis');

    $this->get('/login')
        ->assertOk()
        ->assertSee('Pasos a seguir', false)
        ->assertSeeInOrder(['Paso 1', 'Paso 2', 'Paso 3', 'Paso 4', 'Paso 5', 'Paso 6', 'Paso 7'], false)
        ->assertSee('Avisarme si se libera', false)
        ->assertSee('lleno01@mesaviva.test', false);
});

it('points the waitlist step at the full demo shift when there is one', function () {
    cuentaDemo('luis');
    $fecha = now()->addDays(2);
    $turno = Turno::factory()->create();
    Reserva::factory()->create(['turno_id' => $turno->id, 'fecha_reserva' => $fecha->toDateString(), 'notas' => 'DEMO-ESPERA']);

    $this->get('/login')
        ->assertSee($fecha->translatedFormat('l j \d\e F'), false)
        ->assertSee(substr($turno->hora_inicio, 0, 5), false)
        // Un enlace que abre ese día y turno con 4 personas.
        ->assertSee('fecha='.$fecha->toDateString().'&amp;turno='.$turno->id.'&amp;personas=4', false);
});

it('does not point at a full shift that already passed or has no demo mark', function () {
    cuentaDemo('luis');
    Reserva::factory()->create(['fecha_reserva' => now()->addDays(2)->toDateString(), 'notas' => null]);
    Reserva::factory()->create(['fecha_reserva' => now()->subDays(2)->toDateString(), 'notas' => 'DEMO-ESPERA']);

    $this->get('/login')
        ->assertOk()
        ->assertSee('Paso 3', false)
        ->assertDontSee('personas=4', false);
});
