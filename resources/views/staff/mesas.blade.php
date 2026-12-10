<x-app-layout>
    <x-slot name="header">
        <h2 class="titulo text-3xl text-fg">
            Mesas de hoy
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            <x-auth-session-status :status="session('status')" />

            @if (session('error'))
                <p class="font-medium text-sm text-ocupada">{{ session('error') }}</p>
            @endif

            <div class="space-y-3">
                <p class="text-sm text-muted">{{ $hoy->translatedFormat('l j \d\e F \d\e Y') }}</p>

                <div class="flex flex-wrap gap-2">
                    @foreach ($turnos as $t)
                        <a href="{{ route('mesas.index', ['turno_id' => $t->id]) }}"
                           @class(['btn', 'btn-primary' => $turno?->is($t), 'btn-secondary' => ! $turno?->is($t)])
                           @if ($turno?->is($t)) aria-current="true" @endif>
                            {{ $t->nombre }} · {{ substr($t->hora_inicio, 0, 5) }} a {{ substr($t->hora_fin, 0, 5) }}
                        </a>
                    @endforeach
                </div>
            </div>

            @forelse ($pisos as $piso => $mesas)
                <div class="tarjeta p-4 sm:p-8">
                    <h3 class="titulo text-2xl text-fg">Piso {{ $piso }}</h3>

                    <div class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        @foreach ($mesas as $mesa)
                            <div class="border border-line rounded-xl p-4 space-y-2">
                                <div class="flex items-center gap-3">
                                    <span class="sello" aria-hidden="true">{{ $mesa['numero'] }}</span>
                                    <div class="min-w-0 flex-1">
                                        <p class="titulo text-xl text-fg">Mesa {{ $mesa['numero'] }}</p>
                                        <p class="text-sm text-muted">{{ $mesa['zona'] }} · para {{ $mesa['capacidad'] }}</p>
                                    </div>
                                    <span @class([
                                        'etiqueta',
                                        'etiqueta-libre' => $mesa['estado'] === 'libre',
                                        'etiqueta-apartada' => $mesa['estado'] === 'apartada',
                                        'etiqueta-ocupada' => $mesa['estado'] === 'ocupada',
                                    ])><i @class(['punto', 'punto-apartada' => $mesa['estado'] === 'apartada', 'punto-ocupada' => $mesa['estado'] === 'ocupada']) aria-hidden="true"></i>{{ ['libre' => 'Libre', 'apartada' => 'Reservada', 'ocupada' => 'Ocupada'][$mesa['estado']] ?? $mesa['estado'] }}</span>
                                </div>

                                @if ($mesa['reserva'])
                                    <p class="text-sm text-fg">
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
                                    @elseif ($mesa['reserva']['estado'] === 'sentada' && ! config('mesaviva.pedidos'))
                                        {{-- Sin pedidos no hay cuenta: el personal cierra la visita cuando el cliente se va. --}}
                                        <div class="flex flex-wrap gap-2 pt-1">
                                            <form method="POST" action="{{ route('reservas.terminar', $mesa['reserva']['id']) }}"
                                                  x-data="{ enviando: false }" x-on:submit="enviando = true">
                                                @csrf
                                                @method('PATCH')
                                                <x-secondary-button type="submit" x-bind:disabled="enviando">Terminó</x-secondary-button>
                                            </form>
                                        </div>
                                    {{-- El ticket y el cobro son solo del administrador (T19) y solo existen con los pedidos prendidos. --}}
                                    @elseif ($mesa['reserva']['estado'] === 'sentada' && config('mesaviva.pedidos') && auth()->user()->esAdministrador())
                                        <div class="flex flex-wrap gap-2 pt-1">
                                            <a href="{{ route('tickets.show', $mesa['reserva']['id']) }}" class="btn btn-primary">Cuenta</a>
                                        </div>
                                    @elseif ($mesa['reserva']['estado'] === 'completada')
                                        <div class="flex flex-wrap items-center gap-2 pt-1">
                                            <span class="text-sm text-muted">{{ config('mesaviva.pedidos') ? 'Pagada' : 'Visita terminada' }}</span>
                                            @if (config('mesaviva.pedidos') && auth()->user()->esAdministrador())
                                                <a href="{{ route('tickets.show', $mesa['reserva']['id']) }}" class="btn btn-secondary">Ver ticket</a>
                                            @endif
                                        </div>
                                    @endif
                                @endif
                            </div>
                        @endforeach
                    </div>
                </div>
            @empty
                <div class="tarjeta p-4 sm:p-8">
                    <p class="text-sm text-muted">No hay mesas activas para mostrar.</p>
                </div>
            @endforelse
        </div>
    </div>
</x-app-layout>
