@props(['active'])

@php
$classes = 'inline-flex min-h-[2.75rem] items-center rounded-lg px-3 text-sm font-medium transition-colors '
    . (($active ?? false)
        ? 'bg-surface2 text-fg shadow-[inset_0_-2px_0_var(--c-brass)]'
        : 'text-muted hover:bg-surface2 hover:text-fg');
@endphp

<a {{ $attributes->merge(['class' => $classes]) }} @if ($active ?? false) aria-current="page" @endif>
    {{ $slot }}
</a>
