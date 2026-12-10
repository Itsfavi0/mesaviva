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

            {{-- Buscar a quien llega: por su nombre, entre las reservas de hoy. --}}
            <form method="GET" action="{{ route('mesas.index') }}" role="search" class="tarjeta p-4 sm:p-6 space-y-3">
                <label for="buscar" class="block text-sm font-medium text-fg">Buscar a un cliente de hoy</label>
                <div class="flex flex-wrap items-center gap-2">
                    <x-text-input id="buscar" name="buscar" type="search" class="block w-full sm:w-80" :value="$buscar" maxlength="60"
                                  placeholder="Nombre o apellido" autocomplete="off" />
                    @if ($turno)
                        <input type="hidden" name="turno_id" value="{{ $turno->id }}">
                    @endif
                    <button type="submit" class="btn btn-primary">Buscar</button>
                    @if ($buscar !== '')
                        <a href="{{ route('mesas.index', array_filter(['turno_id' => $turno?->id])) }}" class="btn btn-secondary">Limpiar</a>
                    @endif
                </div>
                @if ($avisoBusqueda)
                    <p role="alert" class="text-sm font-medium text-ocupada">{{ $avisoBusqueda }}</p>
                @endif
            </form>

            @if ($resultados !== null)
                <section class="tarjeta p-4 sm:p-6 space-y-3" aria-labelledby="titulo-resultados">
                    <h3 id="titulo-resultados" class="titulo text-2xl text-fg">
                        {{ $resultados->count() }} {{ $resultados->count() === 1 ? 'reserva' : 'reservas' }} de hoy para «{{ $buscar }}»
                    </h3>

                    @forelse ($resultados as $r)
                        <div class="border border-line rounded-xl p-4 flex flex-wrap items-center gap-3">
                            <span class="sello" aria-hidden="true">{{ $r['mesa'] }}</span>
                            <div class="min-w-0 flex-1">
                                <p class="titulo text-xl text-fg">{{ $r['cliente'] }}</p>
                                <p class="text-sm text-muted">
                                    {{ $r['personas'] }} {{ $r['personas'] === 1 ? 'persona' : 'personas' }} · Mesa {{ $r['mesa'] }} · {{ $r['zona'] }} · Piso {{ $r['piso'] }}
                                    · {{ $r['turno'] }} ({{ $r['hora_inicio'] }} a {{ $r['hora_fin'] }})
                                    @if ($r['hora_llegada'])
                                        · llegó a las {{ $r['hora_llegada'] }}
                                    @endif
                                </p>
                            </div>
                            <span @class(['etiqueta', 'etiqueta-apartada' => $r['estado'] === 'confirmada', 'etiqueta-ocupada' => $r['estado'] === 'sentada', 'border border-line text-muted' => $r['estado'] === 'completada'])>
                                {{ ['confirmada' => 'Reservada', 'sentada' => 'Sentada', 'completada' => config('mesaviva.pedidos') ? 'Pagada' : 'Visita terminada'][$r['estado']] ?? $r['estado'] }}
                            </span>

                            <div class="flex flex-wrap gap-2">
                                @if ($r['estado'] === 'confirmada')
                                    {{-- El botón se desactiva al enviar: un doble clic no repite la acción. --}}
                                    <form method="POST" action="{{ route('reservas.sentar', $r['id']) }}" x-data="{ enviando: false }" x-on:submit="enviando = true">
                                        @csrf
                                        @method('PATCH')
                                        <x-volver-a-mesas :buscar="$buscar" :turno="$turno?->id" />
                                        <x-primary-button x-bind:disabled="enviando">Sentar</x-primary-button>
                                    </form>
                                @elseif ($r['estado'] === 'sentada' && ! config('mesaviva.pedidos'))
                                    <form method="POST" action="{{ route('reservas.terminar', $r['id']) }}" x-data="{ enviando: false }" x-on:submit="if (! confirm(@js('¿Marcar que la visita terminó? No se puede deshacer.'))) { $event.preventDefault(); return; } enviando = true">
                                        @csrf
                                        @method('PATCH')
                                        <x-volver-a-mesas :buscar="$buscar" :turno="$turno?->id" />
                                        <x-secondary-button type="submit" x-bind:disabled="enviando">Terminó</x-secondary-button>
                                    </form>
                                @elseif ($r['estado'] === 'sentada' && config('mesaviva.pedidos') && auth()->user()->esAdministrador())
                                    <a href="{{ route('tickets.show', $r['id']) }}" class="btn btn-primary">Cuenta</a>
                                @endif
                                <a href="{{ route('mesas.index', array_filter(['turno_id' => $r['turno_id'], 'buscar' => $buscar])) }}" class="btn btn-secondary">Ver el turno</a>
                            </div>
                        </div>
                    @empty
                        <p class="text-sm text-muted">No hay reservas de hoy a nombre de «{{ $buscar }}».</p>
                    @endforelse
                </section>
            @endif

            <div class="space-y-3">
                <p class="text-sm text-muted">{{ $hoy->translatedFormat('l j \d\e F \d\e Y') }}</p>

                <div class="flex flex-wrap gap-2">
                    @foreach ($turnos as $t)
                        <a href="{{ route('mesas.index', array_filter(['turno_id' => $t->id, 'buscar' => $buscar])) }}"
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
                                                <x-volver-a-mesas :buscar="$buscar" :turno="$turno?->id" />
                                                <x-primary-button x-bind:disabled="enviando">Sentar</x-primary-button>
                                            </form>
                                            @if ($turnoIniciado)
                                                <form method="POST" action="{{ route('reservas.no-presentado', $mesa['reserva']['id']) }}"
                                                      x-data="{ enviando: false }" x-on:submit="enviando = true">
                                                    @csrf
                                                    @method('PATCH')
                                                    <x-volver-a-mesas :buscar="$buscar" :turno="$turno?->id" />
                                                    <x-secondary-button type="submit" x-bind:disabled="enviando">No se presentó</x-secondary-button>
                                                </form>
                                            @endif
                                        </div>
                                    @elseif ($mesa['reserva']['estado'] === 'sentada' && ! config('mesaviva.pedidos'))
                                        {{-- Sin pedidos no hay cuenta: el personal cierra la visita cuando el cliente se va. --}}
                                        <div class="flex flex-wrap gap-2 pt-1">
                                            <form method="POST" action="{{ route('reservas.terminar', $mesa['reserva']['id']) }}"
                                                  x-data="{ enviando: false }" x-on:submit="if (! confirm(@js('¿Marcar que la visita terminó? No se puede deshacer.'))) { $event.preventDefault(); return; } enviando = true">
                                                @csrf
                                                @method('PATCH')
                                                <x-volver-a-mesas :buscar="$buscar" :turno="$turno?->id" />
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
