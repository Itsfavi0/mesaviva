@props(['disabled' => false])

<input @disabled($disabled) {{ $attributes->merge(['class' => 'min-h-[2.75rem] rounded-lg border-line-strong bg-surface text-fg shadow-sm focus:border-focus focus:ring-focus disabled:opacity-60']) }}>
