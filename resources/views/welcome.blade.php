@php
    $reserva = \App\Services\ReservationService::DIAS_MAXIMOS_ADELANTE;
    $cancelar = \App\Services\ReservationService::HORAS_MINIMAS_PARA_CANCELAR;
    $plural = fn (int $n, string $uno, string $varios) => $n.' '.($n === 1 ? $uno : $varios);
    $pisos = config('salon.pisos');
@endphp

<x-app-layout>
    {{-- Portada: el título, un dato vivo de la noche y las fotos de la carta en marcos de arco. --}}
    <section class="mx-auto grid max-w-7xl items-center gap-10 px-4 pb-12 pt-10 sm:px-6 lg:grid-cols-[1.02fr_0.98fr] lg:gap-12 lg:px-8 lg:pb-16 lg:pt-16" aria-labelledby="titulo-inicio">
        <div>
            <p class="flex items-center gap-3 text-xs font-semibold uppercase tracking-[0.14em] text-muted">
                <span class="h-px w-8 bg-brass" aria-hidden="true"></span>
                Cocina peruana de autor · Solo con reserva
            </p>
            <h1 id="titulo-inicio" class="titulo mt-4 text-5xl text-fg sm:text-6xl lg:text-7xl">
                Tu mesa, <em class="font-medium italic text-link">elegida</em> con calma
            </h1>
            <p class="mt-5 max-w-[46ch] text-lg text-muted">
                Escoge el día, el turno y la mesa exacta del salón: junto al ventanal, en la barra o en el salón privado. Cuando llegas, todo está listo.
            </p>
            <div class="mt-8 flex flex-wrap gap-3">
                <a href="{{ route('reservar') }}" class="btn btn-primary">Reservar una mesa</a>
                <a href="{{ route('menu') }}" class="btn btn-secondary">Ver la carta</a>
            </div>

            @if ($noche && $noche['primero']['resumen']['total'] > 0)
                <p class="tarjeta mt-8 inline-flex items-center gap-3 px-4 py-2.5 text-sm">
                    <span class="punto text-libre" aria-hidden="true"></span>
                    <span>
                        {{ $noche['cuando'] }}, {{ mb_strtolower($noche['primero']['nombre']) }}:
                        <strong class="titulo text-xl">{{ $plural($noche['primero']['resumen']['libres'], 'mesa libre', 'mesas libres') }}</strong>
                        de {{ $noche['primero']['resumen']['total'] }}
                    </span>
                </p>
            @endif
        </div>

        @if ($portada->isNotEmpty())
            <div class="relative mx-auto h-[26rem] w-full max-w-md sm:h-[32rem] lg:h-[35rem] lg:max-w-none" aria-hidden="true">
                <div class="absolute -right-3 top-3 h-full w-[66%] rounded-b-2xl rounded-t-[999px] border border-brass opacity-70"></div>
                <div class="absolute right-0 top-0 h-full w-[66%] overflow-hidden rounded-b-2xl rounded-t-[999px] border border-line-strong">
                    <img src="{{ asset($portada[0]->ruta_imagen) }}" alt="" width="1200" height="655" class="h-full w-full object-cover">
                </div>

                @isset($portada[1])
                    <div class="absolute left-[2%] top-[46%] h-36 w-36 overflow-hidden rounded-full border-4 border-canvas outline outline-2 outline-brass sm:h-44 sm:w-44">
                        <img src="{{ asset($portada[1]->ruta_imagen) }}" alt="" width="1200" height="655" class="h-full w-full object-cover">
                    </div>
                @endisset
                @isset($portada[2])
                    <div class="absolute left-[20%] top-[6%] h-24 w-24 overflow-hidden rounded-full border-4 border-canvas outline outline-2 outline-brass sm:h-28 sm:w-28">
                        <img src="{{ asset($portada[2]->ruta_imagen) }}" alt="" width="1200" height="655" class="h-full w-full object-cover">
                    </div>
                @endisset

                @if ($noche && $noche['mesa_libre'])
                    <div class="tarjeta absolute bottom-4 left-0 right-[34%] flex items-center gap-3 p-3 shadow-lg">
                        <span class="sello">{{ $noche['mesa_libre']['numero'] }}</span>
                        <div class="min-w-0">
                            <p class="titulo text-lg text-fg sm:text-xl">Mesa {{ $noche['mesa_libre']['numero'] }} · {{ $noche['mesa_libre']['zona'] }}</p>
                            <p class="text-xs text-muted">Para {{ $noche['mesa_libre']['capacidad'] }} · libre a las {{ $noche['primero']['inicio'] }}</p>
                        </div>
                    </div>
                @endif
            </div>
        @endif
    </section>

    {{-- Esta noche: las mesas de cada turno, sacadas de las reservas reales. --}}
    @if ($noche)
        <section class="mx-auto max-w-7xl px-4 pb-14 sm:px-6 lg:px-8" aria-labelledby="titulo-noche">
            <div class="mb-5 flex flex-wrap items-end justify-between gap-3">
                <div>
                    <p class="text-sm font-semibold uppercase tracking-[0.12em] text-muted">{{ $noche['fecha']->translatedFormat('l j \d\e F') }}</p>
                    <h2 id="titulo-noche" class="titulo mt-1 text-4xl text-fg">{{ $noche['cuando'] }}</h2>
                </div>
                <p class="text-sm text-muted">Se actualiza con las reservas reales.</p>
            </div>

            <ul class="grid gap-4 md:grid-cols-3">
                @foreach ($noche['turnos'] as $turno)
                    @php
        $r = $turno['resumen'];
@endphp
                    <li class="tarjeta flex flex-col p-5">
                        <p class="text-xs font-semibold uppercase tracking-[0.12em] text-muted">{{ $turno['nombre'] }}</p>
                        <p class="titulo mt-1 text-3xl text-fg">{{ $turno['inicio'] }} – {{ $turno['fin'] }}</p>

                        {{-- Un punto por mesa: anillo = libre, punteado = reservada, lleno = ocupada. --}}
                        <p class="my-4 flex flex-wrap gap-1.5" aria-hidden="true">
                            @for ($i = 0; $i < $r['libres']; $i++)<i class="punto text-libre"></i>@endfor
                            @for ($i = 0; $i < $r['apartadas']; $i++)<i class="punto punto-apartada text-apartada"></i>@endfor
                            @for ($i = 0; $i < $r['ocupadas']; $i++)<i class="punto punto-ocupada text-ocupada"></i>@endfor
                        </p>

                        <p class="mb-5 text-sm text-muted">
                            <strong class="text-fg">{{ $plural($r['libres'], 'libre', 'libres') }}</strong>
                            · {{ $plural($r['apartadas'], 'reservada', 'reservadas') }}
                            · {{ $plural($r['ocupadas'], 'ocupada', 'ocupadas') }}
                        </p>

                        <a href="{{ route('reservar', ['fecha' => $noche['fecha']->toDateString(), 'turno' => $turno['id']]) }}"
                           class="btn {{ $loop->first ? 'btn-primary' : 'btn-secondary' }} mt-auto">Elegir mesa</a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    {{-- La carta: todos los platos disponibles, con filtro por categoría. --}}
    @if ($categorias->isNotEmpty())
        <section class="border-y border-line bg-surface2 py-12" aria-labelledby="titulo-carta" x-data="{ categoria: 0 }">
            <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                <p class="flex items-center gap-3 text-xs font-semibold uppercase tracking-[0.14em] text-muted">
                    <span class="h-px w-8 bg-brass" aria-hidden="true"></span>De la cocina
                </p>
                <h2 id="titulo-carta" class="titulo mt-2 text-4xl text-fg sm:text-5xl">Una carta de {{ $totalPlatos }} platos</h2>

                <div class="mb-6 mt-5 flex flex-wrap gap-2" role="group" aria-label="Categorías de la carta">
                    <button type="button" @click="categoria = 0" :aria-pressed="categoria === 0 ? 'true' : 'false'" aria-pressed="true"
                            class="min-h-[2.5rem] rounded-full border border-line-strong bg-surface px-4 text-sm font-medium text-fg aria-pressed:border-primary aria-pressed:bg-primary aria-pressed:text-on-primary">Todo</button>
                    @foreach ($categorias as $categoria)
                        <button type="button" @click="categoria = {{ $categoria->id }}" :aria-pressed="categoria === {{ $categoria->id }} ? 'true' : 'false'" aria-pressed="false"
                                class="min-h-[2.5rem] rounded-full border border-line-strong bg-surface px-4 text-sm font-medium text-fg aria-pressed:border-primary aria-pressed:bg-primary aria-pressed:text-on-primary">{{ $categoria->nombre }}</button>
                    @endforeach
                </div>
            </div>

            {{-- Fila que se desliza de lado, con un plato por tarjeta. --}}
            <ul class="mx-auto flex max-w-7xl snap-x snap-mandatory gap-4 overflow-x-auto px-4 pb-4 sm:px-6 lg:px-8">
                @foreach ($categorias as $categoria)
                    @foreach ($categoria->platos as $plato)
                        <li x-show="categoria === 0 || categoria === {{ $categoria->id }}"
                            class="w-64 shrink-0 snap-start overflow-hidden rounded-2xl border border-line bg-surface">
                            @if ($plato->ruta_imagen)
                                <img src="{{ asset($plato->ruta_imagen) }}" alt="" width="1200" height="655" loading="lazy" class="aspect-[4/3] w-full object-cover">
                            @endif
                            <div class="p-4">
                                <p class="text-xs font-semibold uppercase tracking-[0.1em] text-muted">{{ $categoria->nombre }}</p>
                                <h3 class="titulo mt-1 text-2xl text-fg">{{ $plato->nombre }}</h3>
                                <p class="titulo mt-2 text-xl text-link">S/ {{ (float) $plato->precio }}</p>
                            </div>
                        </li>
                    @endforeach
                @endforeach
            </ul>

            <div class="mx-auto mt-4 max-w-7xl px-4 sm:px-6 lg:px-8">
                <a href="{{ route('menu') }}" class="btn btn-secondary">Ver la carta completa</a>
            </div>
        </section>
    @endif

    {{-- El salón: el plano real de cada piso con el estado de las mesas. --}}
    <section class="mx-auto grid max-w-7xl items-center gap-10 px-4 py-14 sm:px-6 lg:grid-cols-[0.8fr_1.2fr] lg:gap-12 lg:px-8 lg:py-20" aria-labelledby="titulo-salon">
        <div>
            <p class="flex items-center gap-3 text-xs font-semibold uppercase tracking-[0.14em] text-muted">
                <span class="h-px w-8 bg-brass" aria-hidden="true"></span>El salón
            </p>
            <h2 id="titulo-salon" class="titulo mt-3 text-4xl text-fg sm:text-5xl">Dos pisos, cinco ambientes</h2>
            <p class="mt-4 max-w-prose text-muted">Mira el salón antes de venir y elige la mesa. Cada una muestra cuántas sillas tiene.</p>

            <dl class="mt-6 grid gap-3">
                @foreach ([
                    'Ventanal' => 'Mesas junto a los ventanales, con luz natural.',
                    'Barra' => 'Para ver trabajar a la cocina, con taburetes.',
                    'Salón' => 'El corazón del local, con mesas de 2 a 8.',
                    'Mezzanine' => 'El segundo piso, con vista al salón principal.',
                    'Salón privado' => 'Una mesa larga para 8, alfombrada y apartada.',
                ] as $zona => $descripcion)
                    <div class="flex items-baseline gap-3 border-b border-line pb-3">
                        <dt class="titulo w-32 shrink-0 text-xl text-fg">{{ $zona }}</dt>
                        <dd class="text-sm text-muted">{{ $descripcion }}</dd>
                    </div>
                @endforeach
            </dl>
        </div>

        <div class="tarjeta p-4" x-data="{ piso: 1 }">
            <div class="mb-3 flex flex-wrap items-center gap-2" role="group" aria-label="Piso del plano">
                @foreach ($pisos as $numero => $piso)
                    <button type="button" @click="piso = {{ $numero }}" :aria-pressed="piso === {{ $numero }} ? 'true' : 'false'" aria-pressed="{{ $numero === 1 ? 'true' : 'false' }}"
                            class="btn btn-secondary min-h-0 px-4 py-1.5 text-sm aria-pressed:border-primary aria-pressed:bg-primary aria-pressed:text-on-primary">
                        Piso {{ $numero }}
                        @if ($noche)
                            <span class="ms-1 text-xs opacity-75">· {{ $plural($mesasPorPiso->get($numero, collect())->where('estado', 'libre')->count(), 'libre', 'libres') }}</span>
                        @endif
                    </button>
                @endforeach
                @if ($noche)
                    <span class="ms-auto text-sm text-muted">{{ $noche['cuando'] }}, {{ mb_strtolower($noche['primero']['nombre']) }}</span>
                @endif
            </div>

            @foreach ($pisos as $numero => $piso)
                <div @if ($numero !== 1) x-show="piso === {{ $numero }}" @else x-show="piso === 1" @endif>
                    <x-plano-salon :piso="$numero" :uid="'inicio'.$numero" role="img"
                                   aria-label="Plano del piso {{ $numero }}: {{ $piso['nombre'] }}"
                                   class="block h-auto w-full rounded-lg">
                        @foreach ($mesasPorPiso->get($numero, collect()) as $mesa)
                            <x-plano-mesa :mesa="$mesa" :estado="$mesa['estado']" />
                        @endforeach
                    </x-plano-salon>
                </div>
            @endforeach

            <ul class="mt-4 flex flex-wrap gap-2" aria-label="Cómo se lee el plano">
                <li class="etiqueta etiqueta-libre"><i class="punto" aria-hidden="true"></i>Libre</li>
                <li class="etiqueta etiqueta-apartada"><i class="punto punto-apartada" aria-hidden="true"></i>Reservada</li>
                <li class="etiqueta etiqueta-ocupada"><i class="punto punto-ocupada" aria-hidden="true"></i>Ocupada</li>
            </ul>
        </div>
    </section>

    {{-- Los cuatro pasos, unidos por una línea de puntos. --}}
    <section class="mx-auto max-w-7xl px-4 pb-16 sm:px-6 lg:px-8" aria-labelledby="titulo-pasos">
        <h2 id="titulo-pasos" class="titulo text-4xl text-fg sm:text-5xl">De la reserva a la mesa servida</h2>

        <ol class="relative mt-10 grid gap-8 sm:grid-cols-2 lg:grid-cols-4">
            <li class="absolute left-6 right-[12%] top-6 hidden border-t-2 border-dotted border-brass lg:block" aria-hidden="true"></li>
            @foreach (config('mesaviva.pedidos') ? [
                ['Reservas', 'Fecha, turno y cuántos son. El plano marca dónde no cabe tu grupo.'],
                ['Llegas', 'Te sientan y tu mesa pasa a ocupada en el plano.'],
                ['Pides por rondas', 'Desde tu celular; la cocina ve cada ronda al instante.'],
                ['Tu ticket', 'Al terminar, el detalle de lo que pediste, listo para pagar.'],
            ] : [
                ['Reservas', 'Fecha, turno y cuántos son. El plano marca dónde no cabe tu grupo.'],
                ['Si cambian los planes', 'Cancelas hasta '.\App\Services\ReservationService::HORAS_MINIMAS_PARA_CANCELAR.' horas antes del turno y la mesa vuelve a quedar libre.'],
                ['Llegas', 'Te sientan y tu mesa pasa a ocupada en el plano.'],
                ['Disfrutas', 'La mesa es tuya durante todo tu turno.'],
            ] as $i => [$titulo, $texto])
                <li class="relative">
                    <span class="sello bg-canvas" aria-hidden="true">{{ $i + 1 }}</span>
                    <h3 class="titulo mt-4 text-2xl text-fg">{{ $titulo }}</h3>
                    <p class="mt-1 text-sm text-muted">{{ $texto }}</p>
                </li>
            @endforeach
        </ol>
    </section>

    <section class="bg-primary text-on-primary" aria-labelledby="titulo-cierre">
        <div class="mx-auto flex max-w-7xl flex-col gap-5 px-4 py-10 sm:flex-row sm:items-center sm:justify-between sm:px-6 lg:px-8">
            <div>
                <h2 id="titulo-cierre" class="titulo text-3xl sm:text-4xl">Solo atendemos con reserva</h2>
                <p class="mt-1 opacity-90">Reserva hasta con {{ $reserva }} días de anticipación y cancela hasta {{ $cancelar }} horas antes de tu turno.</p>
            </div>
            <a href="{{ route('reservar') }}" class="btn shrink-0 bg-on-primary text-primary hover:bg-on-primary">Reservar una mesa</a>
        </div>
    </section>
</x-app-layout>
