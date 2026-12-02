<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-4">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                Local
            </h2>
            <a href="{{ route('admin.local.turnos.create') }}"
               class="inline-flex items-center px-4 py-2 bg-gray-800 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 transition ease-in-out duration-150">
                Nuevo turno
            </a>
        </div>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
            <div class="px-4 sm:px-0">
                @include('admin.local._pestanas')
            </div>

            <x-auth-session-status class="px-4 sm:px-0" :status="session('status')" />

            @if (session('error'))
                <p class="px-4 sm:px-0 font-medium text-sm text-red-600">{{ session('error') }}</p>
            @endif

            <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
                @forelse ($turnos as $turno)
                    @if ($loop->first)
                        <ul class="divide-y divide-gray-200">
                    @endif

                    <li class="py-4 flex flex-col sm:flex-row sm:items-center gap-4">
                        <div class="min-w-0 flex-1">
                            <p class="font-medium text-gray-900">
                                {{ $turno->nombre }}
                                @unless ($turno->activo)
                                    <span class="ms-2 inline-flex px-2.5 py-0.5 rounded-full text-xs font-semibold bg-gray-200 text-gray-800">Desactivado</span>
                                @endunless
                            </p>
                            <p class="text-sm text-gray-600">
                                {{ substr($turno->hora_inicio, 0, 5) }} a {{ substr($turno->hora_fin, 0, 5) }}
                                @if ($turno->pendientes > 0)
                                    · {{ $turno->pendientes }} {{ $turno->pendientes === 1 ? 'reserva pendiente' : 'reservas pendientes' }}
                                @endif
                            </p>
                        </div>

                        <div class="flex flex-none items-center gap-2">
                            <a href="{{ route('admin.local.turnos.edit', $turno) }}"
                               class="inline-flex items-center px-4 py-2 bg-white border border-gray-300 rounded-md font-semibold text-xs text-gray-700 uppercase tracking-widest shadow-sm hover:bg-gray-50">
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
                    <p class="text-sm text-gray-600">Todavía no hay turnos. Crea el primero con «Nuevo turno».</p>
                @endforelse
            </div>
        </div>
    </div>
</x-app-layout>
