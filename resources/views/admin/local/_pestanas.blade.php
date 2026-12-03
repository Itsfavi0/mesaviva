{{-- Las tres pantallas de la administración del local. Uso: @include('admin.local._pestanas') --}}
<nav class="flex flex-wrap gap-2" aria-label="Administración del local">
    @foreach ([
        'Mesas' => ['admin.local.mesas.*', 'admin.local.mesas.index'],
        'Turnos' => ['admin.local.turnos.*', 'admin.local.turnos.index'],
        'Días de atención' => ['admin.local.dias.*', 'admin.local.dias.edit'],
    ] as $nombre => [$patron, $ruta])
        <a href="{{ route($ruta) }}"
           @class([
               'inline-flex items-center px-4 py-2 rounded-md border text-sm font-medium',
               'bg-primary border-line-strong text-on-primary' => request()->routeIs($patron),
               'bg-surface border-line-strong text-fg hover:bg-surface2' => ! request()->routeIs($patron),
           ])>{{ $nombre }}</a>
    @endforeach
</nav>
