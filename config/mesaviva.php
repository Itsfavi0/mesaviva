<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Pedidos, cocina, ticket y pago
    |--------------------------------------------------------------------------
    |
    | Decisión de Favio (2026-12-09): el sistema se usa solo para reservar y para saber si el cliente llegó.
    | Con `false` (lo normal) no existen el carrito de la carta, la pantalla de cocina, el ticket ni el cobro:
    | sus rutas responden 404 y sus botones no se dibujan. El código, las tablas y las pruebas se quedan, así
    | que volver a pedir por rondas es poner `PEDIDOS_ACTIVOS=true` en el `.env`. En las pruebas vale `true`
    | (phpunit.xml) y cada prueba que necesita lo contrario lo cambia con `config(['mesaviva.pedidos' => false])`.
    |
    | Con los pedidos apagados, la visita se cierra con el botón «Terminó» de «Mesas de hoy»
    | (`ReservationService::complete`); con ellos prendidos, la cierra el cobro del ticket.
    */

    'pedidos' => (bool) env('PEDIDOS_ACTIVOS', false),

    /*
    |--------------------------------------------------------------------------
    | Reservas pendientes por cliente
    |--------------------------------------------------------------------------
    |
    | Cuántas reservas confirmadas (de hoy en adelante) puede tener a la vez un mismo cliente. Sin tope, una cuenta
    | podía apartar unas 90 mesas (3 turnos × 30 días) y dejar el restaurante «lleno» para los demás. Una reserva
    | cancelada, sentada o ya pasada no cuenta. Se cambia con `MAX_RESERVAS_ACTIVAS` en el `.env`.
    */

    'max_reservas_activas' => (int) env('MAX_RESERVAS_ACTIVAS', 2),

    /*
    |--------------------------------------------------------------------------
    | Cuentas de prueba en el inicio de sesión
    |--------------------------------------------------------------------------
    |
    | Para quien evalúa el sistema: el login lista las cuentas de `UsuariosDemoSeeder` con un clic para rellenarlas.
    | Solo se listan las que EXISTEN en la base (las crea ese seeder, que se niega a correr en producción) y nunca se
    | muestra con `APP_ENV=production`. `MOSTRAR_CUENTAS_DEMO=false` lo apaga del todo. La clave común es
    | `UsuariosDemoSeeder::CLAVE`.
    */

    'mostrar_cuentas_demo' => (bool) env('MOSTRAR_CUENTAS_DEMO', true),

    'cuentas_demo' => [
        ['email' => 'admin@mesaviva.test', 'rol' => 'Administrador', 'detalle' => 'Menú, local, mesas de hoy y reporte'],
        ['email' => 'personal@mesaviva.test', 'rol' => 'Personal', 'detalle' => 'Mesas de hoy: sentar, «no se presentó» y «terminó»'],
        ['email' => 'luis@mesaviva.test', 'rol' => 'Cliente', 'detalle' => 'Sin reservas: reservar y probar la lista de espera'],
        ['email' => 'ana@mesaviva.test', 'rol' => 'Cliente', 'detalle' => '2 reservas (el máximo) y 1 visita'],
        ['email' => 'carla@mesaviva.test', 'rol' => 'Cliente', 'detalle' => 'Sentada hoy: «Estás en la mesa N»'],
        ['email' => 'bruno@mesaviva.test', 'rol' => 'Cliente', 'detalle' => 'Reserva de hoy sin sentar'],
    ],

];
