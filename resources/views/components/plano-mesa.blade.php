{{--
    Una mesa del plano, dibujada en el servidor: sillas, tablero, mantel y número. `estado` es el que devuelve
    AvailabilityService (libre, apartada, ocupada, no_cabe) o `elegida`. La página de reservar la dibuja en
    el navegador con geometria-mesa.js; las cuentas son las mismas (App\Support\GeometriaMesa).
--}}
@props(['mesa', 'estado' => 'libre'])

@php
    use App\Support\GeometriaMesa;

    $salon = config('salon');
    $clase = match ($estado) {
        'libre' => 'mesa-libre',
        'apartada' => 'mesa-apartada',
        'ocupada' => 'mesa-ocupada',
        'elegida' => 'mesa-elegida',
        default => 'mesa-nocabe',
    };
    $x = (float) $mesa['pos_x'];
    $z = (float) $mesa['pos_z'];
    $forma = $mesa['forma'] ?? 'redonda';
    $lado = GeometriaMesa::lado($mesa['capacidad'], $salon['tamano_mesa']);
    $sillas = GeometriaMesa::sillas($forma, $x, $z, $mesa['capacidad'], $lado, $salon['proporcion_rectangular']);
    $largo = $lado * $salon['proporcion_rectangular']['largo'];
    $alto = $lado * $salon['proporcion_rectangular']['ancho'];
    $tamanoNumero = max(0.62, $forma === 'rectangular' ? 0.5 : $lado / 2 * 0.62);
@endphp

<g class="mesa {{ $clase }}" aria-hidden="true">
    @if ($estado === 'elegida')
        <circle cx="{{ $x }}" cy="{{ $z }}" r="{{ max($lado, 1.4) / 2 + 1 }}" class="plano-halo" />
    @endif
    @foreach ($sillas as $silla)
        <rect x="{{ $silla['x'] - 0.3 }}" y="{{ $silla['z'] - 0.22 }}" width="0.6" height="0.44" rx="0.14" class="silla" transform="rotate({{ round($silla['angulo'], 2) }} {{ round($silla['x'], 3) }} {{ round($silla['z'], 3) }})" />
    @endforeach
    @if ($forma === 'rectangular')
        <rect x="{{ $x - $largo / 2 }}" y="{{ $z - $alto / 2 }}" width="{{ $largo }}" height="{{ $alto }}" rx="0.18" class="tablero" />
        <rect x="{{ $x - $largo / 2 + 0.16 }}" y="{{ $z - $alto / 2 + 0.16 }}" width="{{ $largo - 0.32 }}" height="{{ $alto - 0.32 }}" rx="0.1" class="mantel" />
    @else
        <circle cx="{{ $x }}" cy="{{ $z }}" r="{{ $lado / 2 }}" class="tablero" />
        <circle cx="{{ $x }}" cy="{{ $z }}" r="{{ $lado / 2 * 0.78 }}" class="mantel" />
    @endif
    <text x="{{ $x }}" y="{{ $z + 0.02 }}" text-anchor="middle" dominant-baseline="central" font-size="{{ $tamanoNumero }}" class="mesa-numero">{{ $mesa['numero'] }}</text>
</g>
