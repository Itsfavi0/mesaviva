@props(['estado'])

{{-- Etiqueta del estado de una reserva. Usa los mismos colores y puntos que el plano: confirmada = reservada (punteado),
     sentada = ocupada (lleno); lo que ya terminó se ve apagado. Siempre lleva el texto, no solo el color. --}}
@php
    $codigo = $estado->codigo;
    $clase = match ($codigo) {
        'confirmada' => 'etiqueta-apartada',
        'sentada' => 'etiqueta-ocupada',
        default => 'etiqueta-nocabe',
    };
    $punto = match ($codigo) {
        'confirmada' => 'punto-apartada',
        'sentada' => 'punto-ocupada',
        default => '',
    };
@endphp

<span {{ $attributes->merge(['class' => "etiqueta $clase"]) }}><i class="punto {{ $punto }}" aria-hidden="true"></i>{{ $estado->etiqueta }}</span>
