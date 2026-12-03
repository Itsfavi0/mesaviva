@props(['status'])

@if ($status)
    <div {{ $attributes->merge(['class' => 'text-sm font-medium text-libre']) }} role="status">
        {{ $status }}
    </div>
@endif
