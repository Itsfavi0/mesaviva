<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            Mesas de hoy
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
            <x-auth-session-status class="px-4 sm:px-0" :status="session('status')" />

            @if (session('error'))
                <p class="px-4 sm:px-0 font-medium text-sm text-red-600">{{ session('error') }}</p>
            @endif

            <div class="px-4 sm:px-0 space-y-3">
                <p class="text-sm text-gray-600">{{ $hoy->translatedFormat('l j \d\e F \d\e Y') }}</p>

                <div class="flex flex-wrap gap-2">
                    @foreach ($turnos as $t)
                        <a href="{{ route('mesas.index', ['turno_id' => $t->id]) }}"
                           @class([
                               'inline-flex items-center px-4 py-2 rounded-md border text-sm font-medium',
                               'bg-gray-800 border-gray-800 text-white' => $turno?->is($t),
                               'bg-white border-gray-300 text-gray-700 hover:bg-gray-50' => ! $turno?->is($t),
                           ])>
                            {{ $t->nombre }} · {{ substr($t->hora_inicio, 0, 5) }} a {{ substr($t->hora_fin, 0, 5) }}
                        </a>
                    @endforeach
                </div>
            </div>

            @forelse ($pisos as $piso => $mesas)
                <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
                    <h3 class="text-lg font-medium text-gray-900">Piso {{ $piso }}</h3>

                    <div class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        @foreach ($mesas as $mesa)
                            <div class="border border-gray-200 rounded-lg p-4 space-y-2">
                                <div class="flex items-start justify-between gap-2">
                                    <div>
                                        <p class="font-medium text-gray-900">Mesa {{ $mesa['numero'] }}</p>
                                        <p class="text-sm text-gray-500">{{ $mesa['zona'] }} · para {{ $mesa['capacidad'] }}</p>
                                    </div>
                                    <span @class([
                                        'inline-flex px-2.5 py-0.5 rounded-full text-xs font-semibold',
                                        'bg-green-100 text-green-800' => $mesa['estado'] === 'libre',
                                        'bg-amber-100 text-amber-800' => $mesa['estado'] === 'apartada',
                                        'bg-red-100 text-red-800' => $mesa['estado'] === 'ocupada',
                                    ])>{{ $mesa['estado'] }}</span>
                                </div>

                                @if ($mesa['reserva'])
                                    <p class="text-sm text-gray-700">
                                        {{ $mesa['reserva']['cliente'] }} · {{ $mesa['reserva']['personas'] }} {{ $mesa['reserva']['personas'] === 1 ? 'persona' : 'personas' }}
                                        @if ($mesa['reserva']['hora_llegada'])
                                            · llegó a las {{ $mesa['reserva']['hora_llegada'] }}
                                        @endif
                                    </p>

                                    @if ($mesa['reserva']['estado'] === 'confirmada')
                                        <div class="flex flex-wrap gap-2 pt-1">
                                            {{-- El botón se desactiva al enviar: un doble clic no repite la acción. --}}
                                            <form method="POST" action="{{ route('reservas.sentar', $mesa['reserva']['id']) }}"
                                                  x-data="{ enviando: false }" x-on:submit="enviando = true">
                                                @csrf
                                                @method('PATCH')
                                                <x-primary-button x-bind:disabled="enviando">Sentar</x-primary-button>
                                            </form>
                                            @if ($turnoIniciado)
                                                <form method="POST" action="{{ route('reservas.no-presentado', $mesa['reserva']['id']) }}"
                                                      x-data="{ enviando: false }" x-on:submit="enviando = true">
                                                    @csrf
                                                    @method('PATCH')
                                                    <x-secondary-button type="submit" x-bind:disabled="enviando">No se presentó</x-secondary-button>
                                                </form>
                                            @endif
                                        </div>
                                    @endif
                                @endif
                            </div>
                        @endforeach
                    </div>
                </div>
            @empty
                <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
                    <p class="text-sm text-gray-600">No hay mesas activas para mostrar.</p>
                </div>
            @endforelse
        </div>
    </div>
</x-app-layout>
