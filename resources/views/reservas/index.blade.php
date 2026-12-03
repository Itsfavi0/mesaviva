<x-app-layout>
    <x-slot name="header">
        <h2 class="titulo text-3xl text-fg">
            Mis reservas
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            <x-auth-session-status :status="session('status')" />

            @if (session('error'))
                <p class="font-medium text-sm text-ocupada">{{ session('error') }}</p>
            @endif

            @forelse ($reservas as $reserva)
                <div class="tarjeta p-4 sm:p-8 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                    <div class="flex items-center gap-4">
                        <span class="sello" aria-hidden="true">{{ $reserva->mesa->numero }}</span>
                        <div>
                            <h3 class="titulo text-2xl text-fg">
                                Mesa {{ $reserva->mesa->numero }} · Piso {{ $reserva->mesa->piso }} · {{ $reserva->mesa->zona->nombre }}
                            </h3>
                            <p class="mt-1 text-sm text-muted">
                                {{ $reserva->fecha_reserva->translatedFormat('l j \d\e F \d\e Y') }}
                                · {{ $reserva->turno->nombre }} ({{ substr($reserva->turno->hora_inicio, 0, 5) }} a {{ substr($reserva->turno->hora_fin, 0, 5) }})
                                · {{ $reserva->personas }} {{ $reserva->personas === 1 ? 'persona' : 'personas' }}
                            </p>
                            <p class="mt-2"><x-estado-reserva :estado="$reserva->estado" /></p>
                        </div>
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
                <div class="tarjeta p-4 sm:p-8">
                    <p class="text-sm text-muted">Todavía no tienes reservas.</p>
                </div>
            @endforelse
        </div>
    </div>
</x-app-layout>
