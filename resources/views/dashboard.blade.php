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
        <p class="text-xs font-semibold uppercase tracking-[0.12em] text-muted">{{ $hoy->translatedFormat('l j \d\e F') }}</p>
        <h1 class="titulo mt-1 text-4xl text-fg sm:text-5xl">Hola, <em class="font-medium italic text-link">{{ $primerNombre }}</em></h1>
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
                @if ($proxima && $boleto['sentada'])
                    {{-- Ya la sentaron: la pantalla deja de hablar de «llegar» y habla de la mesa. --}}
                    <div class="flex flex-col gap-5 rounded-2xl bg-primary p-6 text-on-primary sm:flex-row sm:items-center sm:p-8">
                        <span class="titulo grid h-24 w-24 shrink-0 place-items-center rounded-full border-4 border-on-primary text-5xl" aria-hidden="true">{{ $proxima->mesa->numero }}</span>
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-[0.12em] opacity-80">Tu próxima reserva</p>
                            <h2 id="titulo-reserva" class="titulo mt-1 text-3xl sm:text-4xl">Estás en la mesa {{ $proxima->mesa->numero }}</h2>
                            <p class="mt-1 opacity-90">
                                {{ $proxima->mesa->zona->nombre }} · Piso {{ $proxima->mesa->piso }} · hasta las {{ substr($proxima->turno->hora_fin, 0, 5) }}.
                                Disfruta tu mesa; la carta está a un toque.
                            </p>
                        </div>
                        <a href="{{ route('menu') }}" class="btn shrink-0 bg-on-primary text-primary hover:bg-on-primary sm:ms-auto">Ver la carta</a>
                    </div>
                @elseif ($proxima)
                    {{-- El boleto: el sello de la mesa a la izquierda (con su talón punteado), el detalle y el plano. --}}
                    <div class="tarjeta grid overflow-hidden rounded-2xl border-line-strong lg:grid-cols-[auto_1fr_22rem]">
                        <div class="grid place-items-center border-b-2 border-dashed border-line-strong p-6 lg:border-b-0 lg:border-r-2 lg:p-8">
                            <span class="titulo grid h-24 w-24 place-items-center rounded-full border-[5px] border-brass text-5xl text-fg" aria-hidden="true">{{ $proxima->mesa->numero }}</span>
                        </div>

                        <div class="p-6 sm:p-8">
                            <p class="text-xs font-semibold uppercase tracking-[0.12em] text-muted">Tu próxima reserva</p>
                            <h2 id="titulo-reserva" class="titulo mt-1 text-4xl text-fg">{{ $boleto['cuando'] }}, {{ mb_strtolower($proxima->turno->nombre) }}</h2>
                            <p class="mt-2 flex flex-wrap items-center gap-x-5 gap-y-1 text-muted">
                                <span><strong class="font-semibold text-fg">{{ substr($proxima->turno->hora_inicio, 0, 5) }} – {{ substr($proxima->turno->hora_fin, 0, 5) }}</strong></span>
                                <span>{{ $proxima->personas }} {{ $proxima->personas === 1 ? 'persona' : 'personas' }}</span>
                                <span>Mesa {{ $proxima->mesa->numero }} · Piso {{ $proxima->mesa->piso }} · {{ $proxima->mesa->zona->nombre }}</span>
                            </p>
                            <p class="mt-3"><x-estado-reserva :estado="$proxima->estado" /></p>

                            <p class="titulo mt-5 text-4xl text-link">
                                {{ $boleto['cuenta'] }}
                                @if (str_starts_with($boleto['cuenta'], 'en '))
                                    <span class="font-sans text-base font-normal text-muted">te esperamos</span>
                                @endif
                            </p>

                            <div class="mt-6 flex flex-wrap items-center gap-x-4 gap-y-3">
                                <a href="{{ route('reservas.index') }}" class="btn btn-primary">Ver mis reservas</a>
                                @if ($boleto['cancelar'])
                                    <p class="text-sm text-muted">{{ $boleto['cancelar'] }}</p>
                                @endif
                            </div>
                        </div>

                        <div class="border-t border-line bg-surface2 p-4 lg:border-l lg:border-t-0">
                            <x-plano-mini :piso="$proxima->mesa->piso" :mesas="$mesasDelPiso" :resaltada="$proxima->mesa"
                                          etiqueta="Plano del piso {{ $proxima->mesa->piso }} con la mesa {{ $proxima->mesa->numero }} resaltada" />
                            <p class="mt-2 text-center text-xs text-muted">Tu mesa, en el piso {{ $proxima->mesa->piso }}</p>
                        </div>
                    </div>
                @else
                    <h2 id="titulo-reserva" class="titulo text-2xl text-fg">Tu próxima reserva</h2>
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
