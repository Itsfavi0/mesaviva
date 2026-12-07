<x-app-layout>
    <x-slot name="header">
        <h2 class="titulo text-3xl text-fg">
            Reservar una mesa
        </h2>
    </x-slot>

    <div class="py-12">
        {{-- Todo lo que necesita el plano viaja en `data-config`; reserve-map-2d.js lo lee y dibuja. --}}
        <div id="reserve-map" data-config="{{ json_encode($configuracion, JSON_THROW_ON_ERROR) }}"
             class="mx-auto grid max-w-7xl gap-6 px-4 sm:px-6 lg:grid-cols-[minmax(0,1fr)_21rem] lg:grid-rows-[auto_1fr] lg:items-start lg:px-8">

            {{-- En el computador: el plano a la izquierda y a la derecha el día, el turno, las personas y la mesa elegida.
                 En el celular se apilan en este orden: primero se elige el día, luego el plano y al final la mesa. --}}
            <div class="tarjeta p-4 sm:p-6 lg:col-start-2 lg:row-start-1">
                <div class="grid grid-cols-1 gap-4">
                    <div>
                        <x-input-label for="fecha" value="Fecha" />
                        <x-text-input id="fecha" data-campo="fecha" type="date" class="mt-1 block w-full"
                                      :min="$configuracion['fecha_minima']" :max="$configuracion['fecha_maxima']"
                                      :value="$configuracion['fecha_minima']" required />
                    </div>

                    <div>
                        <x-input-label for="turno" value="Turno" />
                        <select id="turno" data-campo="turno" class="mt-1 block w-full border-line-strong focus:border-focus focus:ring-focus rounded-lg shadow-sm min-h-[2.75rem]">
                            @foreach ($configuracion['turnos'] as $turno)
                                <option value="{{ $turno['id'] }}">{{ $turno['nombre'] }} ({{ $turno['inicio'] }} a {{ $turno['fin'] }})</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <x-input-label for="personas" value="Personas" />
                        <select id="personas" data-campo="personas" class="mt-1 block w-full border-line-strong focus:border-focus focus:ring-focus rounded-lg shadow-sm min-h-[2.75rem]">
                            @foreach (range(1, 8) as $cantidad)
                                <option value="{{ $cantidad }}" @selected($cantidad === 2)>{{ $cantidad }} {{ $cantidad === 1 ? 'persona' : 'personas' }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <noscript>
                    <p class="mt-4 text-sm text-ocupada">El plano necesita JavaScript para mostrar las mesas.</p>
                </noscript>
            </div>


            <div class="tarjeta space-y-4 p-4 sm:p-8 lg:col-start-1 lg:row-span-2 lg:row-start-1">
                {{-- Un botón por piso; el número de mesas libres lo escribe el JavaScript. --}}
                <div class="flex flex-wrap items-center gap-2" role="group" aria-label="Piso">
                    @foreach ($configuracion['salon']['pisos'] as $numero => $piso)
                        <button type="button" data-piso="{{ $numero }}" aria-pressed="false"
                                class="btn btn-secondary">
                            Piso {{ $numero }}
                            <span data-libres="{{ $numero }}" class="ms-1 text-xs opacity-75"></span>
                        </button>
                    @endforeach
                    <span data-nombre-piso class="text-sm text-muted"></span>
                </div>

                <p data-aviso="plano" role="status" class="hidden text-sm font-medium"></p>

                <p class="sm:hidden text-xs text-muted">Desliza el plano hacia los lados para ver todo el salón.</p>
                {{-- En el celular el plano conserva su tamaño y se desliza: así las mesas siguen siendo fáciles de tocar. --}}
                <div class="overflow-x-auto">
                    <div data-plano class="min-w-[720px]"></div>
                </div>

                {{-- El salón de cada piso (sin mesas) lo dibuja el servidor; reserve-map-2d.js lo copia y le pone las mesas. --}}
                @foreach ($configuracion['salon']['pisos'] as $numero => $piso)
                    <template data-decoracion="{{ $numero }}">
                        <x-plano-salon :piso="$numero" :uid="'reservar'.$numero" class="block h-auto w-full rounded-md" />
                    </template>
                @endforeach

                <ul data-leyenda class="flex flex-wrap gap-2" aria-label="Cómo se lee el plano"></ul>
            </div>


            <div class="tarjeta space-y-3 p-4 sm:p-6 lg:col-start-2 lg:row-start-2">
                <p data-panel-ayuda class="text-sm text-muted">Toca una mesa libre del plano para reservarla.</p>

                <div data-panel class="hidden flex-col gap-4">
                    <div>
                        <h3 data-panel-titulo class="titulo text-2xl text-fg"></h3>
                        <p data-panel-detalle class="mt-1 text-sm text-muted"></p>
                    </div>
                    <x-primary-button type="button" data-reservar class="w-full">Reservar esta mesa</x-primary-button>
                </div>

                <p data-aviso="reserva" role="status" class="hidden text-sm font-medium"></p>
            </div>
        </div>
    </div>

    {{-- Foco del teclado en una mesa: borde oscuro grueso (el contorno del navegador se desmadra en un SVG en metros). --}}
    <style>
        #reserve-map [data-mesa]:focus-visible .tablero { stroke: var(--c-fg); stroke-width: 0.3; }
    </style>

    @vite('resources/js/reserve-map-2d.js')
</x-app-layout>
