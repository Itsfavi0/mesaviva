{{-- Los datos escondidos que hacen que, después de sentar o terminar, «Mesas de hoy» se abra con la misma búsqueda y el mismo turno. --}}
@props(['buscar' => '', 'turno' => null])
@if ($buscar !== '')
    <input type="hidden" name="buscar" value="{{ $buscar }}">
@endif
@if ($turno)
    <input type="hidden" name="turno_id" value="{{ $turno }}">
@endif
