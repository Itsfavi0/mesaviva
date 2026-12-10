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

    'max_reservas_activas' => (int) env('MAX_RESERVAS_ACTIVAS', 4),

];
