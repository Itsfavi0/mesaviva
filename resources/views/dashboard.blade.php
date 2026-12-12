@php
    $usuario = Auth::user();

    // Accesos de trabajo según el rol: [título, descripción, ruta]
    $accesos = [];
    if ($usuario->tieneRol('personal', 'administrador')) {
        $accesos[] = ['Mesas de hoy', 'Mira quién tiene reserva en cada turno y sienta a quienes llegan.', 'mesas.index'];
        if (config('mesaviva.pedidos')) {
            $accesos[] = ['Pedidos en cocina', 'Los pedidos abiertos, del primero al último, para avanzar su estado.', 'cocina'];
        }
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

            {{-- Mensajes de lo que se acaba de hacer (por ejemplo, salir de la lista de espera). --}}
            @if (session('status') || session('error'))
                <div class="space-y-1">
                    <x-auth-session-status :status="session('status')" />
                    @if (session('error'))
                        <p class="text-sm font-medium text-ocupada" role="alert">{{ session('error') }}</p>
                    @endif
                </div>
            @endif

            {{-- Se liberó una mesa que el cliente esperaba: la primera cosa que debe ver. --}}
            @if ($avisos->isNotEmpty())
                <section aria-labelledby="titulo-avisos" class="space-y-4">
                    <h2 id="titulo-avisos" class="titulo text-2xl text-fg">Se liberó una mesa</h2>

                    <ul class="grid gap-3">
                        @foreach ($avisos as $fila)
                            @php $espera = $fila['espera']; @endphp
                            <li class="tarjeta flex flex-col gap-4 border-brass p-5 sm:flex-row sm:items-center sm:justify-between">
                                <div>
                                    <p class="titulo text-2xl text-fg">{{ $fila['cuando'] }}, {{ mb_strtolower($espera->turno->nombre) }}</p>
                                    <p class="mt-1 text-sm text-muted">
                                        {{ substr($espera->turno->hora_inicio, 0, 5) }} – {{ substr($espera->turno->hora_fin, 0, 5) }}
                                        · {{ $espera->personas }} {{ $espera->personas === 1 ? 'persona' : 'personas' }}
                                        · Resérvala antes de que otra persona se la lleve.
                                    </p>
                                </div>
                                <div class="flex flex-wrap items-center gap-3">
                                    <a href="{{ route('reservar', ['fecha' => $espera->fecha_reserva->toDateString(), 'turno' => $espera->turno_id, 'personas' => $espera->personas]) }}" class="btn btn-primary" aria-label="Reservar ahora: {{ $fila['cuando'] }}, {{ mb_strtolower($espera->turno->nombre) }}">Reservar ahora</a>
                                    <form method="POST" action="{{ route('espera.destroy', $espera) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-secondary" aria-label="Descartar aviso: {{ $fila['cuando'] }}, {{ mb_strtolower($espera->turno->nombre) }}">Descartar</button>
                                    </form>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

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
                                @if (config('mesaviva.pedidos'))
                                    Pide cuando quieras: cada pedido es una ronda nueva que llega a la cocina.
                                @else
                                    Que disfrutes tu visita.
                                @endif
                            </p>
                        </div>
                        @if (config('mesaviva.pedidos'))
                            <a href="{{ route('menu') }}" class="btn shrink-0 bg-on-primary text-primary hover:bg-on-primary sm:ms-auto">Pedir a la cocina</a>
                        @else
                            <a href="{{ route('menu') }}" class="btn shrink-0 bg-on-primary text-primary hover:bg-on-primary sm:ms-auto">Ver la carta</a>
                        @endif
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

            {{-- Los turnos llenos en los que el cliente pidió que le avisen si se libera una mesa. --}}
            @if ($esperas->isNotEmpty())
                <section aria-labelledby="titulo-esperas" class="space-y-4">
                    <h2 id="titulo-esperas" class="titulo text-2xl text-fg">Tus esperas</h2>

                    <ul class="tarjeta divide-y divide-line px-5">
                        @foreach ($esperas as $fila)
                            @php $espera = $fila['espera']; @endphp
                            <li class="flex flex-wrap items-center justify-between gap-3 py-4">
                                <div>
                                    <p class="titulo text-xl text-fg">{{ $fila['cuando'] }}, {{ mb_strtolower($espera->turno->nombre) }}</p>
                                    <p class="text-sm text-muted">
                                        {{ substr($espera->turno->hora_inicio, 0, 5) }} – {{ substr($espera->turno->hora_fin, 0, 5) }}
                                        · {{ $espera->personas }} {{ $espera->personas === 1 ? 'persona' : 'personas' }}
                                        · Te avisamos aquí si se libera una mesa.
                                    </p>
                                </div>
                                <form method="POST" action="{{ route('espera.destroy', $espera) }}">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-secondary" aria-label="Salir de la lista: {{ $fila['cuando'] }}, {{ mb_strtolower($espera->turno->nombre) }}">Salir de la lista</button>
                                </form>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            <div class="grid gap-10 lg:grid-cols-[minmax(0,1fr)_20rem] lg:gap-8">
                <div class="min-w-0 space-y-10">
                    {{-- Las reservas que vienen después de la del boleto. --}}
                    @if ($otras->isNotEmpty())
                        <section aria-labelledby="titulo-otras" class="space-y-4">
                            <h2 id="titulo-otras" class="titulo text-2xl text-fg">Tus próximas reservas</h2>

                            <ul class="tarjeta divide-y divide-line px-5">
                                @foreach ($otras as $fila)
                                    @php
                                        $otra = $fila['reserva'];
                                    @endphp
                                    <li class="flex flex-wrap items-center gap-x-4 gap-y-2 py-4">
                                        <span class="sello" aria-hidden="true">{{ $otra->mesa->numero }}</span>
                                        <div class="min-w-0 flex-1">
                                            <p class="titulo text-xl text-fg">{{ $fila['cuando'] }}, {{ mb_strtolower($otra->turno->nombre) }}</p>
                                            <p class="text-sm text-muted">
                                                {{ substr($otra->turno->hora_inicio, 0, 5) }} – {{ substr($otra->turno->hora_fin, 0, 5) }}
                                                · Mesa {{ $otra->mesa->numero }} · {{ $otra->mesa->zona->nombre }}
                                                · {{ $otra->personas }} {{ $otra->personas === 1 ? 'persona' : 'personas' }}
                                            </p>
                                        </div>
                                        <x-estado-reserva :estado="$otra->estado" />
                                    </li>
                                @endforeach
                            </ul>

                            <a href="{{ route('reservas.index') }}" class="btn btn-secondary">Ver todas mis reservas</a>
                        </section>
                    @endif

                    {{-- Unos platos de la carta (cambian cada día). --}}
                    @if ($platos->isNotEmpty())
                        <section aria-labelledby="titulo-carta" class="space-y-4">
                            <div class="flex flex-wrap items-end justify-between gap-3">
                                <h2 id="titulo-carta" class="titulo text-2xl text-fg">De la carta</h2>
                                <a href="{{ route('menu') }}" class="text-sm font-medium text-link underline underline-offset-4">Ver la carta completa</a>
                            </div>

                            <ul class="grid grid-cols-2 gap-4 xl:grid-cols-4">
                                @foreach ($platos as $plato)
                                    <li class="overflow-hidden rounded-2xl border border-line bg-surface">
                                        <img src="{{ asset($plato->ruta_imagen) }}" alt="" width="1200" height="655" loading="lazy" class="aspect-[4/3] w-full object-cover">
                                        <div class="p-3 sm:p-4">
                                            <p class="text-xs font-semibold uppercase tracking-[0.08em] text-muted">{{ $plato->categoria?->nombre }}</p>
                                            <h3 class="titulo mt-1 text-lg text-fg sm:text-xl">{{ $plato->nombre }}</h3>
                                            <p class="titulo mt-1 text-lg text-link">S/ {{ (float) $plato->precio }}</p>
                                        </div>
                                    </li>
                                @endforeach
                            </ul>
                        </section>
                    @endif
                </div>

                <aside class="space-y-6" aria-label="Información del restaurante">
                    {{-- Los horarios que puede elegir: unos días, cada uno con sus turnos y las mesas libres. --}}
                    @if ($horarios->isNotEmpty())
                        <section class="tarjeta p-5" aria-labelledby="titulo-reservar-visita" x-data="{ dia: 0 }">
                            <h2 id="titulo-reservar-visita" class="titulo text-2xl text-fg">Reserva tu próxima visita</h2>
                            <p class="mt-1 text-sm text-muted">Elige el día y el turno; la mesa la escoges en el plano.</p>

                            <div class="mt-4 flex flex-wrap gap-1.5" role="group" aria-label="Día">
                                @foreach ($horarios as $i => $dia)
                                    <button type="button" @click="dia = {{ $i }}" :aria-pressed="dia === {{ $i }} ? 'true' : 'false'" aria-pressed="{{ $i === 0 ? 'true' : 'false' }}"
                                            class="min-h-[2.25rem] rounded-full border border-line-strong bg-surface px-3 text-sm font-medium text-fg aria-pressed:border-primary aria-pressed:bg-primary aria-pressed:text-on-primary">{{ $dia['corta'] }}</button>
                                @endforeach
                            </div>

                            @foreach ($horarios as $i => $dia)
                                <div x-show="dia === {{ $i }}" class="mt-4">
                                    <p class="text-xs font-semibold uppercase tracking-[0.12em] text-muted">{{ $dia['etiqueta'] }}</p>

                                    <ul class="mt-2 space-y-2">
                                        @foreach ($dia['turnos'] as $turno)
                                            <li>
                                                @if ($turno['libres'] > 0)
                                                    <a href="{{ route('reservar', ['fecha' => $dia['fecha'], 'turno' => $turno['id']]) }}"
                                                       class="flex items-center justify-between gap-3 rounded-xl border border-line bg-surface px-4 py-3 transition-colors hover:bg-surface2">
                                                        <span>
                                                            <span class="titulo block text-xl text-fg">{{ $turno['inicio'] }} – {{ $turno['fin'] }}</span>
                                                            <span class="text-xs text-muted">{{ $turno['nombre'] }}</span>
                                                        </span>
                                                        <span class="text-sm font-medium text-libre">{{ $turno['libres'] }} {{ $turno['libres'] === 1 ? 'libre' : 'libres' }}</span>
                                                    </a>
                                                @else
                                                    <div class="flex items-center justify-between gap-3 rounded-xl border border-line bg-surface2 px-4 py-3">
                                                        <span>
                                                            <span class="titulo block text-xl text-muted">{{ $turno['inicio'] }} – {{ $turno['fin'] }}</span>
                                                            <span class="text-xs text-muted">{{ $turno['nombre'] }}</span>
                                                        </span>
                                                        <span class="text-sm font-medium text-muted">Completo</span>
                                                    </div>
                                                @endif
                                            </li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endforeach
                        </section>
                    @endif

                    <section class="tarjeta p-5" aria-labelledby="titulo-visitas">
                        <h2 id="titulo-visitas" class="text-xs font-semibold uppercase tracking-[0.12em] text-muted">Tus visitas</h2>
                        <p class="titulo mt-1 text-4xl text-fg">{{ $visitas }} {{ $visitas === 1 ? 'visita' : 'visitas' }}</p>
                        <p class="mt-1 text-sm text-muted">
                            {{ $visitas === 0 ? 'Tu primera visita te espera.' : 'Gracias por sentarte en nuestras mesas.' }}
                        </p>
                    </section>

                    <section class="tarjeta p-5" aria-labelledby="titulo-horarios">
                        <h2 id="titulo-horarios" class="titulo text-2xl text-fg">Horarios y reglas</h2>
                        <p class="mt-1 text-sm text-muted">Abrimos {{ $dias }}.</p>

                        <ul class="mt-3 divide-y divide-line text-sm">
                            @foreach ($turnos as $turno)
                                <li class="flex items-baseline justify-between gap-3 py-2">
                                    <span class="text-fg">{{ $turno->nombre }}</span>
                                    <span class="text-muted">{{ substr($turno->hora_inicio, 0, 5) }} – {{ substr($turno->hora_fin, 0, 5) }}</span>
                                </li>
                            @endforeach
                        </ul>

                        <p class="mt-3 text-sm text-muted">
                            Reserva hasta {{ \App\Services\ReservationService::DIAS_MAXIMOS_ADELANTE }} días antes.
                            Cancela hasta {{ \App\Services\ReservationService::HORAS_MINIMAS_PARA_CANCELAR }} horas antes de tu turno.
                        </p>
                    </section>
                </aside>
            </div>
        </div>
    </div>
</x-app-layout>
