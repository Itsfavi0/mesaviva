@php
    $soles = fn (float|string $monto) => 'S/ '.number_format((float) $monto, 2);
    $porcentaje = fn (?float $valor) => $valor === null ? '—' : number_format($valor * 100, 0).' %';
    $hoy = \Carbon\CarbonImmutable::today();
    $atajos = [
        'Últimos 7 días' => [$hoy->subDays(6), $hoy],
        'Últimos 14 días' => [$hoy->subDays(13), $hoy],
        'Últimos 30 días' => [$hoy->subDays(29), $hoy],
        'Este mes' => [$hoy->startOfMonth(), $hoy],
    ];

    // Lo que dibuja report-chart.js. Las etiquetas de los días ya van en español desde aquí.
    $datosGraficas = [
        'ventas' => [
            'etiquetas' => $ventas->map(fn ($dia) => \Carbon\CarbonImmutable::parse($dia['fecha'])->translatedFormat('D j M'))->all(),
            'valores' => $ventas->map(fn ($dia) => (float) $dia['total'])->all(),
        ],
        'platos' => [
            'etiquetas' => $platos->pluck('nombre')->all(),
            'valores' => $platos->pluck('cantidad')->all(),
        ],
        'ocupacion' => [
            'etiquetas' => $ocupacion->map(fn ($dia) => \Carbon\CarbonImmutable::parse($dia['fecha'])->translatedFormat('D j M'))->all(),
            // Un día cerrado va como null: la línea se corta en vez de caer a 0 %.
            'valores' => $ocupacion->map(fn ($dia) => $dia['ocupacion'] === null ? null : round($dia['ocupacion'] * 100, 1))->all(),
        ],
    ];
@endphp

<x-app-layout :titulo="$conPedidos ? 'Reporte de ventas' : 'Reporte de reservas'">
    <x-slot name="header">
        <div class="flex flex-wrap items-baseline justify-between gap-3">
            <h2 class="titulo text-3xl text-fg">{{ $conPedidos ? 'Reporte de ventas' : 'Reporte de reservas' }}</h2>
            <p class="text-sm text-muted">
                Del {{ $desde->translatedFormat('j \d\e F \d\e Y') }} al {{ $hasta->translatedFormat('j \d\e F \d\e Y') }}
            </p>
        </div>
    </x-slot>

    <div class="py-12">
        <div id="reporte" data-reporte="{{ json_encode($datosGraficas, JSON_THROW_ON_ERROR) }}"
             class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            {{-- Elegir el rango de fechas. --}}
            <form method="GET" action="{{ route('reportes.index') }}" class="tarjeta p-4 sm:p-6 space-y-4">
                <div class="flex flex-wrap items-end gap-4">
                    <div>
                        <x-input-label for="desde" value="Desde" />
                        <x-text-input id="desde" name="desde" type="date" class="mt-1 block" :value="$valorDesde" required />
                    </div>
                    <div>
                        <x-input-label for="hasta" value="Hasta" />
                        <x-text-input id="hasta" name="hasta" type="date" class="mt-1 block" :value="$valorHasta" required />
                    </div>
                    <button type="submit" class="btn btn-primary">Ver reporte</button>
                </div>
                @if ($errores->any())
                    <div role="alert" class="space-y-1">
                        <x-input-error :messages="$errores->get('desde')" />
                        <x-input-error :messages="$errores->get('hasta')" />
                        <p class="text-xs text-muted">Mientras tanto se muestran los últimos 14 días.</p>
                    </div>
                @endif

                <div class="flex flex-wrap gap-2" aria-label="Rangos rápidos">
                    @foreach ($atajos as $texto => [$inicio, $fin])
                        @php $actual = $inicio->isSameDay($desde) && $fin->isSameDay($hasta); @endphp
                        <a href="{{ route('reportes.index', ['desde' => $inicio->toDateString(), 'hasta' => $fin->toDateString()]) }}"
                           @class(['etiqueta', 'etiqueta-elegida' => $actual, 'border border-line text-fg hover:bg-surface2' => ! $actual])
                           @if ($actual) aria-current="true" @endif>
                            {{ $texto }}
                        </a>
                    @endforeach
                </div>
            </form>

            {{-- Las cifras del rango. Sin pedidos no hay ventas: se cuenta quién llegó y quién no. --}}
            @unless ($conPedidos)
                <dl class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
                    <div class="tarjeta p-5">
                        <dt class="text-sm text-muted">Reservas</dt>
                        <dd class="titulo text-4xl text-fg mt-1">{{ $asistencia['reservas'] }}</dd>
                        <dd class="text-xs text-muted mt-1">{{ $asistencia['canceladas'] }} {{ $asistencia['canceladas'] === 1 ? 'cancelada' : 'canceladas' }} · {{ $asistencia['por_llegar'] }} por llegar</dd>
                    </div>
                    <div class="tarjeta p-5">
                        <dt class="text-sm text-muted">Llegaron</dt>
                        <dd class="titulo text-4xl text-fg mt-1">{{ $asistencia['llegaron'] }}</dd>
                        <dd class="text-xs text-muted mt-1">Reservas que se sentaron</dd>
                    </div>
                    <div class="tarjeta p-5">
                        <dt class="text-sm text-muted">No se presentaron</dt>
                        <dd class="titulo text-4xl text-fg mt-1">{{ $asistencia['no_presentado'] }}</dd>
                        <dd class="text-xs text-muted mt-1">Mesas que quedaron vacías</dd>
                    </div>
                    <div class="tarjeta p-5">
                        <dt class="text-sm text-muted">Asistencia</dt>
                        <dd class="titulo text-4xl text-fg mt-1">{{ $porcentaje($asistencia['asistencia']) }}</dd>
                        <dd class="text-xs text-muted mt-1">Llegaron entre quienes tenían que llegar</dd>
                    </div>
                    <div class="tarjeta p-5">
                        <dt class="text-sm text-muted">Ocupación media</dt>
                        <dd class="titulo text-4xl text-fg mt-1">{{ $porcentaje($ocupacionMedia) }}</dd>
                        <dd class="text-xs text-muted mt-1">Mesas que llegaron entre las disponibles, los días que abre</dd>
                    </div>
                </dl>
            @endunless

            @if ($conPedidos)
            <dl class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div class="tarjeta p-5">
                    <dt class="text-sm text-muted">Vendido</dt>
                    <dd class="titulo text-4xl text-fg mt-1">{{ $soles($total) }}</dd>
                    <dd class="text-xs text-muted mt-1">
                        @if ($mejorDia)
                            Mejor día: {{ \Carbon\CarbonImmutable::parse($mejorDia['fecha'])->translatedFormat('l j \d\e F') }} ({{ $soles($mejorDia['total']) }})
                        @else
                            Sin cobros en estas fechas
                        @endif
                    </dd>
                </div>
                <div class="tarjeta p-5">
                    <dt class="text-sm text-muted">Cuentas cobradas</dt>
                    <dd class="titulo text-4xl text-fg mt-1">{{ $cuentas }}</dd>
                    <dd class="text-xs text-muted mt-1">{{ $cuentas }} {{ $cuentas === 1 ? 'cuenta' : 'cuentas' }} en {{ $ventas->count() }} {{ $ventas->count() === 1 ? 'día' : 'días' }}</dd>
                </div>
                <div class="tarjeta p-5">
                    <dt class="text-sm text-muted">Ticket promedio</dt>
                    <dd class="titulo text-4xl text-fg mt-1">{{ $promedio === null ? '—' : $soles($promedio) }}</dd>
                    <dd class="text-xs text-muted mt-1">Lo vendido entre las cuentas cobradas</dd>
                </div>
                <div class="tarjeta p-5">
                    <dt class="text-sm text-muted">Ocupación media</dt>
                    <dd class="titulo text-4xl text-fg mt-1">{{ $porcentaje($ocupacionMedia) }}</dd>
                    <dd class="text-xs text-muted mt-1">Mesas que llegaron entre las disponibles, los días que abre</dd>
                </div>
            </dl>
            @endif

            {{-- Ventas por día. --}}
            @if ($conPedidos)
            <section class="tarjeta p-4 sm:p-6 space-y-4" aria-labelledby="titulo-ventas">
                <h3 id="titulo-ventas" class="titulo text-2xl text-fg">Ventas por día</h3>
                <div class="relative h-72">
                    <canvas data-grafica="ventas" role="img" aria-label="Gráfica de barras: lo vendido cada día. Los datos están en la tabla de abajo."></canvas>
                </div>
                <details class="text-sm">
                    <summary class="cursor-pointer text-link">Ver los datos en una tabla</summary>
                    <table class="mt-3 w-full max-w-md">
                        <thead><tr class="text-left text-muted"><th class="py-1 font-medium">Día</th><th class="py-1 text-right font-medium">Vendido</th></tr></thead>
                        <tbody class="divide-y divide-line">
                            @foreach ($ventas as $dia)
                                <tr>
                                    <td class="py-1 text-fg">{{ \Carbon\CarbonImmutable::parse($dia['fecha'])->translatedFormat('l j \d\e F') }}</td>
                                    <td class="py-1 text-right text-fg tabular-nums">{{ $soles($dia['total']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </details>
            </section>
            @endif

            <div @class(['grid gap-6', 'lg:grid-cols-2' => $conPedidos])>
                {{-- Platos más vendidos. --}}
                @if ($conPedidos)
                <section class="tarjeta p-4 sm:p-6 space-y-4" aria-labelledby="titulo-platos">
                    <h3 id="titulo-platos" class="titulo text-2xl text-fg">Platos más vendidos</h3>
                    @if ($platos->isEmpty())
                        <p class="text-sm text-muted">Todavía no hay cuentas pagadas con platos en estas fechas.</p>
                    @else
                        <div class="relative h-72">
                            <canvas data-grafica="platos" role="img" aria-label="Gráfica de barras: unidades vendidas de cada plato. Los datos están en la lista de abajo."></canvas>
                        </div>
                        <ol class="text-sm divide-y divide-line">
                            @foreach ($platos as $plato)
                                <li class="flex justify-between gap-3 py-1">
                                    <span class="text-fg">{{ $loop->iteration }}. {{ $plato['nombre'] }}</span>
                                    <span class="text-muted tabular-nums">{{ $plato['cantidad'] }} {{ $plato['cantidad'] === 1 ? 'unidad' : 'unidades' }}</span>
                                </li>
                            @endforeach
                        </ol>
                    @endif
                </section>
                @endif

                {{-- Ocupación. --}}
                <section class="tarjeta p-4 sm:p-6 space-y-4" aria-labelledby="titulo-ocupacion">
                    <h3 id="titulo-ocupacion" class="titulo text-2xl text-fg">Ocupación por día</h3>
                    <div class="relative h-72">
                        <canvas data-grafica="ocupacion" role="img" aria-label="Gráfica de línea: porcentaje del local que se llenó cada día. Los datos están en la tabla de abajo."></canvas>
                    </div>
                    <p class="text-xs text-muted">
                        Reservas que llegaron ({{ $conPedidos ? 'sentadas o pagadas' : 'sentadas o terminadas' }}) entre mesas activas por turnos activos. Los días cerrados y los que aún no llegan no se cuentan.
                    </p>
                    <details class="text-sm">
                        <summary class="cursor-pointer text-link">Ver los datos en una tabla</summary>
                        <table class="mt-3 w-full">
                            <thead><tr class="text-left text-muted"><th class="py-1 font-medium">Día</th><th class="py-1 text-right font-medium">Ocupación</th></tr></thead>
                            <tbody class="divide-y divide-line">
                                @foreach ($ocupacion as $dia)
                                    <tr>
                                        <td class="py-1 text-fg">{{ \Carbon\CarbonImmutable::parse($dia['fecha'])->translatedFormat('l j \d\e F') }}</td>
                                        <td class="py-1 text-right text-fg tabular-nums">{{ $dia['ocupacion'] === null ? ($dia['motivo'] === 'cerrado' ? 'Cerrado' : 'Todavía no') : $porcentaje($dia['ocupacion']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </details>
                </section>
            </div>
        </div>
    </div>

    @vite('resources/js/report-chart.js')
</x-app-layout>
