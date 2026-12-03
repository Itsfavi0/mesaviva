@props(['active'])

@php
$classes = 'block w-full rounded-lg px-3 py-3 text-start text-base transition-colors '
    . (($active ?? false)
        ? 'bg-surface2 font-semibold text-fg'
        : 'font-medium text-muted hover:bg-surface2 hover:text-fg');
@endphp

<a {{ $attributes->merge(['class' => $classes]) }} @if ($active ?? false) aria-current="page" @endif>
    {{ $slot }}
</a>
