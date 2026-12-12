<?php

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;

test('reset password link screen can be rendered', function () {
    $response = $this->get('/forgot-password');

    $response->assertStatus(200);
});

test('reset password link can be requested', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->post('/forgot-password', ['email' => $user->email]);

    Notification::assertSentTo($user, ResetPassword::class);
});

test('reset password screen can be rendered', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->post('/forgot-password', ['email' => $user->email]);

    Notification::assertSentTo($user, ResetPassword::class, function ($notification) {
        $response = $this->get('/reset-password/'.$notification->token);

        $response->assertStatus(200);

        return true;
    });
});

test('password can be reset with valid token', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->post('/forgot-password', ['email' => $user->email]);

    Notification::assertSentTo($user, ResetPassword::class, function ($notification) use ($user) {
        $response = $this->post('/reset-password', [
            'token' => $notification->token,
            'email' => $user->email,
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('login'));

        return true;
    });
});

test('forgot password screen warns that no emails are sent when the mailer only writes to the log', function () {
    // Con `log` (o `array`) el enlace nunca llega a la bandeja de nadie: la pantalla lo dice en vez de parecer rota.
    config(['mail.default' => 'log']);

    $this->get('/forgot-password')
        ->assertOk()
        ->assertSee('no se envían correos', false)
        ->assertSee('cuentas de prueba', false);
});

test('forgot password screen shows no warning when a real mailer is configured', function () {
    config(['mail.default' => 'smtp']);

    $this->get('/forgot-password')
        ->assertOk()
        ->assertDontSee('no se envían correos', false);
});
