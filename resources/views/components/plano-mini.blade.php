{{--
    Plano pequeño de un piso con UNA mesa resaltada: la del panel del cliente. Las demás mesas son círculos sin
    sillas ni estado. `mesas` son las mesas activas de ese piso (modelos o arreglos con pos_x, pos_z, capacidad, forma).
--}}
@props(['piso', 'mesas', 'resaltada', 'etiqueta'])

@php
    use App\Support\GeometriaMesa;

    $salon = config('salon');
@endphp

<x-plano-salon :piso="$piso" :uid="'mini'.$piso" :simple="true" role="img" aria-label="{{ $etiqueta }}" class="block h-auto w-full rounded-lg">
    @foreach ($mesas as $mesa)
        @php
            $esMia = $mesa['id'] === $resaltada['id'];
            $lado = GeometriaMesa::lado($mesa['capacidad'], $salon['tamano_mesa']) * 1.25;
            $largo = $lado * $salon['proporcion_rectangular']['largo'];
            $alto = $lado * $salon['proporcion_rectangular']['ancho'];
            $x = (float) $mesa['pos_x'];
            $z = (float) $mesa['pos_z'];
        @endphp
        @if ($esMia)
            <circle cx="{{ $x }}" cy="{{ $z }}" r="{{ $lado / 2 + 1.1 }}" class="plano-halo" />
        @endif
        @if (($mesa['forma'] ?? 'redonda') === 'rectangular')
            <rect x="{{ $x - $largo / 2 }}" y="{{ $z - $alto / 2 }}" width="{{ $largo }}" height="{{ $alto }}" rx="0.2" class="{{ $esMia ? 'mini-mesa mini-mia' : 'mini-mesa' }}" />
        @else
            <circle cx="{{ $x }}" cy="{{ $z }}" r="{{ $lado / 2 }}" class="{{ $esMia ? 'mini-mesa mini-mia' : 'mini-mesa' }}" />
        @endif
        @if ($esMia)
            <text x="{{ $x }}" y="{{ $z + 0.02 }}" text-anchor="middle" dominant-baseline="central" font-size="1.4" class="mesa-numero mini-numero">{{ $mesa['numero'] }}</text>
        @endif
    @endforeach
</x-plano-salon>
