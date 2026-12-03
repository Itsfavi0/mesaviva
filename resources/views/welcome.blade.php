@php
    // Plano de ejemplo del piso 1 (solo ilustra cómo se ve el mapa; los estados reales salen de las reservas).
    // [x, z (metros), forma, capacidad, estado, número]
    $ejemplo = [
        [4.0, 4.0, 'redonda', 2, 'libre', 1],
        [8.5, 4.0, 'cuadrada', 4, 'apartada', 2],
        [13.0, 4.0, 'redonda', 6, 'ocupada', 3],
        [18.0, 4.0, 'redonda', 4, 'libre', 4],
        [4.0, 9.0, 'cuadrada', 4, 'libre', 5],
        [10.0, 9.0, 'rectangular', 8, 'nocabe', 6],
        [16.5, 9.0, 'redonda', 2, 'libre', 7],
        [6.0, 14.0, 'redonda', 4, 'apartada', 8],
        [12.0, 14.0, 'cuadrada', 4, 'libre', 9],
        [18.0, 14.0, 'redonda', 2, 'ocupada', 10],
    ];
    // Cada estado tiene también su propio trazo: fino, punteado, grueso (no depende solo del color).
    $trazos = [
        'libre' => ['mesa-libre', 0.1, null, 1],
        'apartada' => ['mesa-apartada', 0.14, '0.28 0.16', 1],
        'ocupada' => ['mesa-ocupada', 0.26, null, 1],
        'nocabe' => ['mesa-nocabe', 0.08, null, 0.7],
    ];
    $tamanos = config('salon.tamano_mesa');
    $proporcion = config('salon.proporcion_rectangular');
    $ancho = config('salon.ancho');
    $fondo = config('salon.fondo');
    $escalera = config('salon.pisos.1.escalera');
@endphp

<x-app-layout>
    <div class="mx-auto max-w-7xl px-4 py-10 sm:px-6 sm:py-14 lg:px-8">
        <section class="grid items-center gap-10 lg:grid-cols-[1fr_1.1fr] lg:gap-14" aria-labelledby="titulo-inicio">
            <div>
                <h1 id="titulo-inicio" class="titulo text-5xl text-fg sm:text-6xl">Elige tu mesa en el plano</h1>
                <p class="mt-5 max-w-prose text-lg text-muted">
                    MesaViva atiende solo con reserva. Escoges fecha, turno y la mesa exacta del salón, y todo está listo cuando llegas.
                </p>
                <div class="mt-8 flex flex-wrap gap-3">
                    <a href="{{ route('reservar') }}" class="btn btn-primary">Reservar una mesa</a>
                    <a href="{{ route('menu') }}" class="btn btn-secondary">Ver la carta</a>
                </div>
            </div>

            <div class="tarjeta p-4 sm:p-5">
                <div class="mb-3 flex flex-wrap items-center gap-2">
                    <span class="btn btn-primary pointer-events-none min-h-0 px-4 py-1.5 text-sm" aria-hidden="true">Piso 1</span>
                    <span class="btn btn-secondary pointer-events-none min-h-0 px-4 py-1.5 text-sm" aria-hidden="true">Piso 2</span>
                    <span class="ms-auto text-sm text-muted">Ejemplo del plano</span>
                </div>

                <svg viewBox="0 0 {{ $ancho }} {{ $fondo }}" class="h-auto w-full rounded-lg" role="img"
                     aria-label="Ejemplo del plano del piso 1 con diez mesas: cinco libres, dos reservadas, dos ocupadas y una donde no cabe un grupo grande.">
                    <rect x="0.1" y="0.1" width="{{ $ancho - 0.2 }}" height="{{ $fondo - 0.2 }}" class="plano-pared" stroke-width="0.2" />
                    <rect x="{{ $escalera['x'] }}" y="{{ $escalera['z'] }}" width="{{ $escalera['ancho'] }}" height="{{ $escalera['largo'] }}" class="plano-escalera" stroke-width="0.08" />
                    <text x="{{ $escalera['x'] + $escalera['ancho'] }}" y="{{ $escalera['z'] - 0.3 }}" text-anchor="end" font-size="0.5" class="plano-rotulo">{{ $escalera['etiqueta'] }}</text>
                    <text x="{{ $ancho / 2 }}" y="{{ $fondo - 0.4 }}" text-anchor="middle" font-size="0.55" class="plano-rotulo">▼ Entrada</text>

                    @foreach ($ejemplo as [$x, $z, $forma, $capacidad, $estado, $numero])
                        @php
                            [$clase, $grosor, $trazo, $opacidad] = $trazos[$estado];
                            $lado = ($tamanos[$capacidad] ?? 1.2) * 1.7; // más grandes que en el plano real, para que la ilustración se lea
                            $atributos = 'class="'.$clase.'" stroke-width="'.$grosor.'" opacity="'.$opacidad.'"'.($trazo ? ' stroke-dasharray="'.$trazo.'"' : '');
                        @endphp
                        @if ($forma === 'rectangular')
                            @php $largo = $lado * $proporcion['largo']; $alto = $lado * $proporcion['ancho']; @endphp
                            <rect {!! $atributos !!} x="{{ $x - $largo / 2 }}" y="{{ $z - $alto / 2 }}" width="{{ $largo }}" height="{{ $alto }}" rx="0.15" />
                        @elseif ($forma === 'cuadrada')
                            <rect {!! $atributos !!} x="{{ $x - $lado / 2 }}" y="{{ $z - $lado / 2 }}" width="{{ $lado }}" height="{{ $lado }}" rx="0.1" />
                        @else
                            <circle {!! $atributos !!} cx="{{ $x }}" cy="{{ $z }}" r="{{ $lado / 2 }}" />
                        @endif
                        <text x="{{ $x }}" y="{{ $z }}" text-anchor="middle" dominant-baseline="central" font-size="1.1" class="mesa-numero">{{ $numero }}</text>
                    @endforeach
                </svg>

                <ul class="mt-4 flex flex-wrap gap-2" aria-label="Cómo se lee el plano">
                    <li class="etiqueta etiqueta-libre"><i class="punto" aria-hidden="true"></i>Libre</li>
                    <li class="etiqueta etiqueta-apartada"><i class="punto punto-apartada" aria-hidden="true"></i>Reservada</li>
                    <li class="etiqueta etiqueta-ocupada"><i class="punto punto-ocupada" aria-hidden="true"></i>Ocupada</li>
                    <li class="etiqueta etiqueta-nocabe"><i class="punto" aria-hidden="true"></i>No cabe tu grupo</li>
                </ul>
            </div>
        </section>

        <section class="mt-16 sm:mt-24" aria-labelledby="titulo-pasos">
            <h2 id="titulo-pasos" class="titulo text-4xl text-fg">De la reserva a la mesa servida</h2>

            <ol class="mt-8 grid gap-8 md:grid-cols-3">
                <li class="flex gap-4">
                    <span class="sello" aria-hidden="true">1</span>
                    <div>
                        <h3 class="titulo text-2xl text-fg">Reservas</h3>
                        <p class="mt-1 text-muted">Eliges fecha, turno y cuántas personas son. El plano te marca las mesas donde tu grupo no cabe.</p>
                    </div>
                </li>
                <li class="flex gap-4">
                    <span class="sello" aria-hidden="true">2</span>
                    <div>
                        <h3 class="titulo text-2xl text-fg">Llegas y te sientan</h3>
                        <p class="mt-1 text-muted">El personal confirma tu llegada y tu mesa pasa a ocupada en el plano.</p>
                    </div>
                </li>
                <li class="flex gap-4">
                    <span class="sello" aria-hidden="true">3</span>
                    <div>
                        <h3 class="titulo text-2xl text-fg">Pides por rondas</h3>
                        <p class="mt-1 text-muted">Desde tu celular pides en cada ronda; la cocina ve el pedido y al final tienes tu ticket.</p>
                    </div>
                </li>
            </ol>
        </section>

        <section class="tarjeta mt-16 flex flex-col gap-5 p-6 sm:mt-24 sm:flex-row sm:items-center sm:justify-between sm:p-8" aria-labelledby="titulo-cierre">
            <div>
                <h2 id="titulo-cierre" class="titulo text-3xl text-fg">Solo atendemos con reserva</h2>
                <p class="mt-1 text-muted">Reserva hasta con {{ \App\Services\ReservationService::DIAS_MAXIMOS_ADELANTE }} días de anticipación y cancela hasta {{ \App\Services\ReservationService::HORAS_MINIMAS_PARA_CANCELAR }} horas antes de tu turno.</p>
            </div>
            <a href="{{ route('reservar') }}" class="btn btn-primary shrink-0">Reservar una mesa</a>
        </section>
    </div>
</x-app-layout>
