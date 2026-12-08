<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head', ['titulo' => $attributes->get('titulo')])
    </head>
    <body class="font-sans antialiased">
        <a href="#contenido" class="print:hidden sr-only z-50 rounded-lg bg-primary px-4 py-2 font-semibold text-on-primary focus:not-sr-only focus:fixed focus:left-4 focus:top-4">
            Saltar al contenido
        </a>

        <div class="min-h-screen bg-canvas">
            {{-- Al imprimir (el ticket, por ejemplo) solo sale el contenido, sin menú ni encabezado. --}}
            <div class="print:hidden">
                @include('layouts.navigation')
            </div>

            @isset($header)
                <header class="border-b border-line bg-surface print:hidden">
                    <div class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8">
                        {{ $header }}
                    </div>
                </header>
            @endisset

            <main id="contenido">
                {{ $slot }}
            </main>
        </div>
    </body>
</html>
