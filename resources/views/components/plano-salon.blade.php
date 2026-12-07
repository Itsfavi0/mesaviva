{{--
    El salón de un piso visto desde arriba, sin mesas: piso de madera, paredes con doble trazo, ventanas, puerta,
    barra, muebles, plantas, alfombra, baranda y escalera. Todo sale de config/salon.php y se mide en metros.
    Las mesas van en el slot (components/plano-mesa) o las agrega reserve-map-2d.js.

    Con `simple`, el piso es liso (sin tablones): es el plano pequeño del panel del cliente.
--}}
@props(['piso', 'uid' => 'p', 'simple' => false])

@php
    $salon = config('salon');
    $ancho = $salon['ancho'];
    $fondo = $salon['fondo'];
    $escalera = $salon['pisos'][$piso]['escalera'];
    $deco = $salon['pisos'][$piso]['decoracion'];
    $puerta = $deco['puerta'];
@endphp

<svg viewBox="-1 -1 {{ $ancho + 2 }} {{ $fondo + 2.2 }}" {{ $attributes }}>
    @unless ($simple)
        <defs>
            {{-- Tablones de 0,8 m con juntas escalonadas. --}}
            <pattern id="tablones-{{ $uid }}" width="1.6" height="3.2" patternUnits="userSpaceOnUse">
                <rect width="1.6" height="3.2" class="plano-piso-a" />
                <rect x="0.8" width="0.8" height="1.6" class="plano-piso-b" />
                <rect y="1.6" width="0.8" height="1.6" class="plano-piso-b" />
                <path d="M0 0V3.2M0.8 0V3.2M0 1.6H0.8M0.8 0.8H1.6M0.8 2.4H1.6" class="plano-grano" />
            </pattern>
        </defs>
        <rect x="0" y="0" width="{{ $ancho }}" height="{{ $fondo }}" fill="url(#tablones-{{ $uid }})" />
    @else
        <rect x="0" y="0" width="{{ $ancho }}" height="{{ $fondo }}" class="plano-piso-a" />
    @endunless

    @if ($deco['alfombra'])
        <rect x="{{ $deco['alfombra']['x'] }}" y="{{ $deco['alfombra']['z'] }}" width="{{ $deco['alfombra']['ancho'] }}" height="{{ $deco['alfombra']['largo'] }}" rx="0.3" class="plano-alfombra" />
    @endif

    @foreach ($deco['rotulos'] as $rotulo)
        <text x="{{ $rotulo['x'] }}" y="{{ $rotulo['z'] }}" text-anchor="middle" font-size="0.62" class="plano-rotulo">{{ $rotulo['texto'] }}</text>
    @endforeach

    @if ($deco['barra'])
        @php
        $barra = $deco['barra'];
@endphp
        <rect x="{{ $barra['x'] }}" y="{{ $barra['z'] }}" width="{{ $barra['ancho'] }}" height="{{ $barra['largo'] }}" rx="0.35" class="plano-barra" />
        <text x="{{ $barra['x'] + $barra['ancho'] / 2 }}" y="{{ $barra['z'] + $barra['largo'] / 2 + 0.2 }}" text-anchor="middle" font-size="0.62" class="plano-rotulo plano-rotulo-mueble">{{ $barra['etiqueta'] }}</text>
        @for ($i = 0; $i < $barra['taburetes']; $i++)
            <circle cx="{{ $barra['x'] + $barra['ancho'] / $barra['taburetes'] * ($i + 0.5) }}" cy="{{ $barra['z'] + $barra['largo'] + 0.55 }}" r="0.3" class="plano-taburete" />
        @endfor
    @endif

    @foreach ($deco['muebles'] as $mueble)
        <rect x="{{ $mueble['x'] }}" y="{{ $mueble['z'] }}" width="{{ $mueble['ancho'] }}" height="{{ $mueble['largo'] }}" rx="0.2" class="plano-mueble" />
        <text x="{{ $mueble['x'] + $mueble['ancho'] + 0.3 }}" y="{{ $mueble['z'] + $mueble['largo'] / 2 + 0.2 }}" font-size="0.52" class="plano-rotulo">{{ $mueble['etiqueta'] }}</text>
    @endforeach

    @if ($deco['baranda'])
        <polyline points="{{ collect($deco['baranda'])->map(fn ($punto) => $punto[0].','.$punto[1])->implode(' ') }}" class="plano-baranda" />
    @endif

    {{-- Paredes: un trazo grueso y otro fino por dentro. --}}
    <rect x="0" y="0" width="{{ $ancho }}" height="{{ $fondo }}" class="plano-pared" />
    <rect x="0.22" y="0.22" width="{{ $ancho - 0.44 }}" height="{{ $fondo - 0.44 }}" class="plano-pared-fina" />

    @foreach ($deco['ventanas'] as $ventana)
        @php
            $largo = $ventana['hasta'] - $ventana['desde'];
            [$x, $y, $w, $h, $x1, $y1, $x2, $y2] = match ($ventana['pared']) {
                'izquierda' => [-0.12, $ventana['desde'], 0.5, $largo, 0.13, $ventana['desde'], 0.13, $ventana['hasta']],
                'derecha' => [$ancho - 0.38, $ventana['desde'], 0.5, $largo, $ancho - 0.13, $ventana['desde'], $ancho - 0.13, $ventana['hasta']],
                'arriba' => [$ventana['desde'], -0.12, $largo, 0.5, $ventana['desde'], 0.13, $ventana['hasta'], 0.13],
                'abajo' => [$ventana['desde'], $fondo - 0.38, $largo, 0.5, $ventana['desde'], $fondo - 0.13, $ventana['hasta'], $fondo - 0.13],
            };
        @endphp
        <rect x="{{ $x }}" y="{{ $y }}" width="{{ $w }}" height="{{ $h }}" class="plano-ventana" />
        <line x1="{{ $x1 }}" y1="{{ $y1 }}" x2="{{ $x2 }}" y2="{{ $y2 }}" class="plano-ventana-linea" />
    @endforeach

    {{-- La puerta de entrada (solo en la pared de abajo): hueco, hoja abierta y arco de giro. --}}
    @if ($puerta)
        @php
        $abertura = $puerta['hasta'] - $puerta['desde'];
@endphp
        <rect x="{{ $puerta['desde'] }}" y="{{ $fondo - 0.18 }}" width="{{ $abertura }}" height="0.36" class="plano-hueco" />
        <path d="M{{ $puerta['desde'] }} {{ $fondo }}A{{ $abertura }} {{ $abertura }} 0 0 0 {{ $puerta['hasta'] }} {{ $fondo - $abertura }}" class="plano-puerta-arco" />
        <path d="M{{ $puerta['desde'] }} {{ $fondo }}V{{ $fondo - $abertura }}" class="plano-puerta" />
        <text x="{{ ($puerta['desde'] + $puerta['hasta']) / 2 }}" y="{{ $fondo + 1.25 }}" text-anchor="middle" font-size="0.66" class="plano-rotulo">{{ $puerta['etiqueta'] }}</text>
    @endif

    {{-- Escalera: peldaños, una flecha (sube en el piso 1, baja en el 2) y su cartel debajo. --}}
    <rect x="{{ $escalera['x'] }}" y="{{ $escalera['z'] }}" width="{{ $escalera['ancho'] }}" height="{{ $escalera['largo'] }}" class="plano-escalera" />
    @for ($i = 1; $i < 12; $i++)
        <path d="M{{ $escalera['x'] }} {{ $escalera['z'] + $i * $escalera['largo'] / 12 }}H{{ $escalera['x'] + $escalera['ancho'] }}" class="plano-peldano" />
    @endfor
    @php
        $centro = $escalera['x'] + $escalera['ancho'] / 2;
        $arriba = $escalera['z'] + 0.9;
        $abajo = $escalera['z'] + $escalera['largo'] - 0.9;
        $flecha = $piso === 1
            ? "M{$centro} {$abajo}V{$arriba}M".($centro - 0.5).' '.($arriba + 0.6)."L{$centro} {$arriba}L".($centro + 0.5).' '.($arriba + 0.6)
            : "M{$centro} {$arriba}V{$abajo}M".($centro - 0.5).' '.($abajo - 0.6)."L{$centro} {$abajo}L".($centro + 0.5).' '.($abajo - 0.6);
    @endphp
    <path d="{{ $flecha }}" class="plano-flecha" />
    <text x="{{ $escalera['x'] + $escalera['ancho'] }}" y="{{ $escalera['z'] + $escalera['largo'] + 0.75 }}" text-anchor="end" font-size="0.55" class="plano-rotulo">{{ $escalera['etiqueta'] }}</text>

    @foreach ($deco['plantas'] as [$x, $z])
        <circle cx="{{ $x }}" cy="{{ $z }}" r="0.55" class="plano-planta-hoja" />
        <circle cx="{{ $x }}" cy="{{ $z }}" r="0.3" class="plano-planta-centro" />
    @endforeach

    {{ $slot }}
</svg>
