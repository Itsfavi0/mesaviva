@props(['codigo', 'titulo', 'mensaje', 'volver' => true])

{{--
    Páginas de error con la marca (404, 403, 419, 429, 500, 503). Usan la plantilla de invitados a propósito: no consulta
    la sesión ni el usuario, así que sigue funcionando aunque el error venga de la base de datos. No muestran el mensaje
    técnico de la excepción ni la traza (con APP_DEBUG=false, Laravel tampoco las enseña).
--}}
<x-guest-layout :titulo="$titulo">
    <div class="py-4 text-center">
        <p class="titulo text-6xl text-link" aria-hidden="true">{{ $codigo }}</p>
        <h1 class="titulo mt-2 text-3xl text-fg">{{ $titulo }}</h1>
        <p class="mt-3 text-sm text-muted">{{ $mensaje }}</p>

        <div class="mt-6 flex flex-col justify-center gap-3 sm:flex-row">
            <a href="{{ url('/') }}" class="btn btn-primary">Ir al inicio</a>
            @if ($volver)
                <button type="button" onclick="history.length > 1 ? history.back() : location.assign('{{ url('/') }}')" class="btn btn-secondary">Volver atrás</button>
            @endif
        </div>
    </div>
</x-guest-layout>
