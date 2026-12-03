{{-- Plantilla de las páginas abiertas a todos (no necesitan sesión): usa el mismo menú y estilo que el resto. --}}
<x-app-layout :titulo="$titulo ?? null">
    @isset($header)
        <x-slot name="header">{{ $header }}</x-slot>
    @endisset

    {{ $slot }}
</x-app-layout>
