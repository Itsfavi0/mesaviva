{{-- Botón redondo de tema. Muestra la luna en claro y el sol en oscuro (ver .tema-* en app.css); lo maneja resources/js/theme.js. --}}
<button type="button" data-tema-toggle {{ $attributes->merge(['class' => 'tema-btn']) }}>
    <svg class="tema-luna" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M20 14.5A8 8 0 0 1 9.5 4 8 8 0 1 0 20 14.5z"/></svg>
    <svg class="tema-sol" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>
    <span class="tema-luna sr-only">Cambiar a tema oscuro</span>
    <span class="tema-sol sr-only">Cambiar a tema claro</span>
</button>
