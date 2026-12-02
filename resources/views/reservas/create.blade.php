<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            Reservar una mesa
        </h2>
    </x-slot>

    <div class="py-12">
        {{-- Todo lo que necesita el plano viaja en `data-config`; reserve-map-2d.js lo lee y dibuja. --}}
        <div id="reserve-map" data-config="{{ json_encode($configuracion, JSON_THROW_ON_ERROR) }}"
             class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">

            <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <x-input-label for="fecha" value="Fecha" />
                        <x-text-input id="fecha" data-campo="fecha" type="date" class="mt-1 block w-full"
                                      :min="$configuracion['fecha_minima']" :max="$configuracion['fecha_maxima']"
                                      :value="$configuracion['fecha_minima']" required />
                    </div>

                    <div>
                        <x-input-label for="turno" value="Turno" />
                        <select id="turno" data-campo="turno" class="mt-1 block w-full border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm">
                            @foreach ($configuracion['turnos'] as $turno)
                                <option value="{{ $turno['id'] }}">{{ $turno['nombre'] }} ({{ $turno['inicio'] }} a {{ $turno['fin'] }})</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <x-input-label for="personas" value="Personas" />
                        <select id="personas" data-campo="personas" class="mt-1 block w-full border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm">
                            @foreach (range(1, 8) as $cantidad)
                                <option value="{{ $cantidad }}" @selected($cantidad === 2)>{{ $cantidad }} {{ $cantidad === 1 ? 'persona' : 'personas' }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <noscript>
                    <p class="mt-4 text-sm text-red-600">El plano necesita JavaScript para mostrar las mesas.</p>
                </noscript>
            </div>

            <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg space-y-4">
                {{-- Un botón por piso; el número de mesas libres lo escribe el JavaScript. --}}
                <div class="flex flex-wrap items-center gap-2" role="group" aria-label="Piso">
                    @foreach ($configuracion['salon']['pisos'] as $numero => $piso)
                        <button type="button" data-piso="{{ $numero }}" aria-pressed="false"
                                class="px-4 py-2 rounded-md border text-sm font-medium">
                            Piso {{ $numero }}
                            <span data-libres="{{ $numero }}" class="ms-1 text-xs opacity-75"></span>
                        </button>
                    @endforeach
                    <span data-nombre-piso class="text-sm text-gray-600"></span>
                </div>

                <p data-aviso="plano" role="status" class="hidden text-sm font-medium"></p>

                <p class="sm:hidden text-xs text-gray-500">Desliza el plano hacia los lados para ver todo el salón.</p>
                {{-- En el celular el plano conserva su tamaño y se desliza: así las mesas siguen siendo fáciles de tocar. --}}
                <div class="overflow-x-auto">
                    <div data-plano class="min-w-[720px]"></div>
                </div>

                <ul data-leyenda class="flex flex-wrap gap-x-4 gap-y-2 text-sm text-gray-700"></ul>
            </div>

            <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg space-y-3">
                <p data-panel-ayuda class="text-sm text-gray-600">Toca una mesa libre del plano para reservarla.</p>

                <div data-panel class="hidden flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                    <div>
                        <h3 data-panel-titulo class="text-lg font-medium text-gray-900"></h3>
                        <p data-panel-detalle class="mt-1 text-sm text-gray-600"></p>
                    </div>
                    <x-primary-button type="button" data-reservar>Reservar esta mesa</x-primary-button>
                </div>

                <p data-aviso="reserva" role="status" class="hidden text-sm font-medium"></p>
            </div>
        </div>
    </div>

    {{-- Foco del teclado en una mesa: borde oscuro grueso (el contorno del navegador se desmadra en un SVG en metros). --}}
    <style>
        #reserve-map [data-mesa]:focus-visible > :first-child { stroke: #111827; stroke-width: 0.3; }
    </style>

    @vite('resources/js/reserve-map-2d.js')
</x-app-layout>
