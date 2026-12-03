@php
    $usuario = Auth::user();

    // Accesos de trabajo según el rol: [título, descripción, ruta]
    $accesos = [];
    if ($usuario->tieneRol('personal', 'administrador')) {
        $accesos[] = ['Mesas de hoy', 'Mira quién tiene reserva en cada turno y sienta a quienes llegan.', 'mesas.index'];
        $accesos[] = ['Pedidos en cocina', 'Los pedidos abiertos, del primero al último, para avanzar su estado.', 'cocina'];
    }
    if ($usuario->esAdministrador()) {
        $accesos[] = ['Administrar el menú', 'Platos, categorías, alérgenos y fotos de la carta.', 'admin.menu.index'];
        $accesos[] = ['Administrar el local', 'Mesas, turnos y días de atención.', 'admin.local.mesas.index'];
    }
@endphp

<x-app-layout titulo="Inicio">
    <x-slot name="header">
        <h1 class="titulo text-3xl text-fg sm:text-4xl">Hola, {{ $primerNombre }}</h1>
    </x-slot>

    <div class="py-10 sm:py-12">
        <div class="mx-auto max-w-7xl space-y-10 px-4 sm:px-6 lg:px-8">

            @if ($accesos)
                <section aria-labelledby="titulo-trabajo" class="space-y-4">
                    <h2 id="titulo-trabajo" class="titulo text-2xl text-fg">Tu trabajo</h2>

                    <ul class="grid gap-3 sm:grid-cols-2">
                        @foreach ($accesos as [$titulo, $descripcion, $ruta])
                            <li>
                                <a href="{{ route($ruta) }}" class="tarjeta flex h-full items-center justify-between gap-4 p-5 transition-colors hover:bg-surface2">
                                    <span>
                                        <span class="titulo block text-2xl text-fg">{{ $titulo }}</span>
                                        <span class="mt-1 block text-sm text-muted">{{ $descripcion }}</span>
                                    </span>
                                    <svg class="h-5 w-5 shrink-0 text-brass" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                        <path fill-rule="evenodd" d="M7.21 14.77a.75.75 0 01.02-1.06L11.168 10 7.23 6.29a.75.75 0 111.04-1.08l4.5 4.25a.75.75 0 010 1.08l-4.5 4.25a.75.75 0 01-1.06-.02z" clip-rule="evenodd" />
                                    </svg>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            <section aria-labelledby="titulo-reserva" class="space-y-4">
                <h2 id="titulo-reserva" class="titulo text-2xl text-fg">Tu próxima reserva</h2>

                @if ($proxima)
                    <div class="tarjeta flex flex-col gap-5 p-5 sm:flex-row sm:items-center sm:justify-between sm:p-6">
                        <div class="flex items-center gap-4">
                            <span class="sello" aria-hidden="true">{{ $proxima->mesa->numero }}</span>
                            <div>
                                <p class="titulo text-2xl text-fg">
                                    Mesa {{ $proxima->mesa->numero }} · Piso {{ $proxima->mesa->piso }} · {{ $proxima->mesa->zona->nombre }}
                                </p>
                                <p class="mt-1 text-sm text-muted">
                                    {{ $proxima->fecha_reserva->translatedFormat('l j \d\e F') }}
                                    · {{ $proxima->turno->nombre }} ({{ substr($proxima->turno->hora_inicio, 0, 5) }} a {{ substr($proxima->turno->hora_fin, 0, 5) }})
                                    · {{ $proxima->personas }} {{ $proxima->personas === 1 ? 'persona' : 'personas' }}
                                </p>
                                <p class="mt-2"><x-estado-reserva :estado="$proxima->estado" /></p>
                            </div>
                        </div>

                        <a href="{{ route('reservas.index') }}" class="btn btn-secondary">Ver mis reservas</a>
                    </div>
                @else
                    <div class="tarjeta flex flex-col gap-4 p-5 sm:flex-row sm:items-center sm:justify-between sm:p-6">
                        <div>
                            <p class="titulo text-2xl text-fg">Todavía no tienes una reserva próxima</p>
                            <p class="mt-1 text-sm text-muted">Elige fecha, turno y la mesa que prefieres en el plano.</p>
                        </div>
                        <a href="{{ route('reservar') }}" class="btn btn-primary">Reservar una mesa</a>
                    </div>
                @endif
            </section>

            <section aria-labelledby="titulo-carta" class="space-y-4">
                <h2 id="titulo-carta" class="titulo text-2xl text-fg">La carta</h2>
                <div class="tarjeta flex flex-col gap-4 p-5 sm:flex-row sm:items-center sm:justify-between sm:p-6">
                    <p class="max-w-prose text-muted">Revisa los platos y sus alérgenos antes de venir.</p>
                    <a href="{{ route('menu') }}" class="btn btn-secondary">Ver la carta</a>
                </div>
            </section>
        </div>
    </div>
</x-app-layout>
