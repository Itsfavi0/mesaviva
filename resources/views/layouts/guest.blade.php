<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head', ['titulo' => $titulo ?? null])
    </head>
    <body class="font-sans antialiased">
        <div class="flex min-h-screen flex-col items-center bg-canvas px-4 pt-6 sm:justify-center sm:pt-0">
            <div class="flex w-full justify-end sm:fixed sm:right-6 sm:top-6 sm:w-auto">
                <x-theme-toggle />
            </div>

            <a href="{{ url('/') }}" class="mt-2 rounded-lg" aria-label="MesaViva, ir al inicio">
                <x-wordmark class="[&_svg]:h-10 [&_svg]:w-10 [&_.titulo]:text-4xl" />
            </a>

            <main class="tarjeta mb-8 mt-6 w-full overflow-hidden px-6 py-6 sm:max-w-md">
                {{ $slot }}
            </main>
        </div>
    </body>
</html>
