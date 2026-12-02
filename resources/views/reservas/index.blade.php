<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            Mis reservas
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
            <x-auth-session-status class="px-4 sm:px-0" :status="session('status')" />

            @if (session('error'))
                <p class="px-4 sm:px-0 font-medium text-sm text-red-600">{{ session('error') }}</p>
            @endif

            @forelse ($reservas as $reserva)
                <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                    <div>
                        <h3 class="text-lg font-medium text-gray-900">
                            Mesa {{ $reserva->mesa->numero }} · Piso {{ $reserva->mesa->piso }} · {{ $reserva->mesa->zona->nombre }}
                        </h3>
                        <p class="mt-1 text-sm text-gray-600">
                            {{ $reserva->fecha_reserva->translatedFormat('l j \d\e F \d\e Y') }}
                            · {{ $reserva->turno->nombre }} ({{ substr($reserva->turno->hora_inicio, 0, 5) }} a {{ substr($reserva->turno->hora_fin, 0, 5) }})
                        </p>
                        <p class="mt-1 text-sm text-gray-600">
                            {{ $reserva->personas }} {{ $reserva->personas === 1 ? 'persona' : 'personas' }}
                            · Estado: {{ $reserva->estado->etiqueta }}
                        </p>
                    </div>

                    @if ($reserva->estado->codigo === 'confirmada')
                        @can('cancel', $reserva)
                            {{-- El botón se desactiva al enviar: un doble clic no repite la cancelación. --}}
                            <form method="POST" action="{{ route('reservas.destroy', $reserva) }}"
                                  x-data="{ enviando: false }" x-on:submit="enviando = true">
                                @csrf
                                @method('DELETE')
                                <x-danger-button x-bind:disabled="enviando">Cancelar reserva</x-danger-button>
                            </form>
                        @endcan
                    @endif
                </div>
            @empty
                <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
                    <p class="text-sm text-gray-600">Todavía no tienes reservas.</p>
                </div>
            @endforelse
        </div>
    </div>
</x-app-layout>
