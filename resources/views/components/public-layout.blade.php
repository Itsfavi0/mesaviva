<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ isset($titulo) ? $titulo.' · ' : '' }}{{ config('app.name', 'MesaViva') }}</title>

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans antialiased">
        <div class="min-h-screen bg-gray-100">
            {{-- Plantilla para las páginas abiertas a todos (no necesitan sesión). --}}
            <nav class="bg-white border-b border-gray-100">
                <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between gap-4">
                    <a href="{{ url('/') }}" class="text-lg font-semibold text-gray-800">{{ config('app.name', 'MesaViva') }}</a>

                    <div class="flex items-center gap-4 text-sm font-medium">
                        <a href="{{ route('menu') }}" class="text-gray-900">Carta</a>

                        @auth
                            <a href="{{ route('reservar') }}" class="text-gray-600 hover:text-gray-900">Reservar</a>
                            <a href="{{ route('reservas.index') }}" class="text-gray-600 hover:text-gray-900">Mis reservas</a>
                        @else
                            <a href="{{ route('login') }}" class="text-gray-600 hover:text-gray-900">Iniciar sesión</a>
                            <a href="{{ route('register') }}" class="text-gray-600 hover:text-gray-900">Registrarse</a>
                        @endauth
                    </div>
                </div>
            </nav>

            @isset($header)
                <header class="bg-white shadow">
                    <div class="max-w-7xl mx-auto py-6 px-4 sm:px-6 lg:px-8">
                        {{ $header }}
                    </div>
                </header>
            @endisset

            <main>
                {{ $slot }}
            </main>
        </div>
    </body>
</html>
