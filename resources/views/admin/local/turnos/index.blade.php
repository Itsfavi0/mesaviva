<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-4">
            <h2 class="titulo text-3xl text-fg">
                Local
            </h2>
            <a href="{{ route('admin.local.turnos.create') }}"
               class="btn btn-primary">
                Nuevo turno
            </a>
        </div>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            <div>
                @include('admin.local._pestanas')
            </div>

            <x-auth-session-status :status="session('status')" />

            @if (session('error'))
                <p class="font-medium text-sm text-ocupada">{{ session('error') }}</p>
            @endif

            <div class="tarjeta p-4 sm:p-8">
                @forelse ($turnos as $turno)
                    @if ($loop->first)
                        <ul class="divide-y divide-line">
                    @endif

                    <li class="py-4 flex flex-col sm:flex-row sm:items-center gap-4">
                        <div class="min-w-0 flex-1">
                            <p class="font-medium text-fg">
                                {{ $turno->nombre }}
                                @unless ($turno->activo)
                                    <span class="ms-2 inline-flex px-2.5 py-0.5 rounded-full text-xs font-semibold bg-surface2 text-fg">Desactivado</span>
                                @endunless
                            </p>
                            <p class="text-sm text-muted">
                                {{ substr($turno->hora_inicio, 0, 5) }} a {{ substr($turno->hora_fin, 0, 5) }}
                                @if ($turno->pendientes > 0)
                                    · {{ $turno->pendientes }} {{ $turno->pendientes === 1 ? 'reserva pendiente' : 'reservas pendientes' }}
                                @endif
                            </p>
                        </div>

                        <div class="flex flex-none items-center gap-2">
                            <a href="{{ route('admin.local.turnos.edit', $turno) }}"
                               class="btn btn-secondary">
                                Editar
                            </a>
                            <form method="POST" action="{{ route('admin.local.turnos.destroy', $turno) }}"
                                  onsubmit="return confirm(@js('¿Borrar el turno '.$turno->nombre.'?'))">
                                @csrf
                                @method('DELETE')
                                <x-danger-button>Borrar</x-danger-button>
                            </form>
                        </div>
                    </li>

                    @if ($loop->last)
                        </ul>
                    @endif
                @empty
                    <p class="text-sm text-muted">Todavía no hay turnos. Crea el primero con «Nuevo turno».</p>
                @endforelse
            </div>
        </div>
    </div>
</x-app-layout>
