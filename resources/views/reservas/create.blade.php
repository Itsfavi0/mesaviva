<x-app-layout>
    <x-slot name="header">
        <h2 class="titulo text-3xl text-fg">
            Reservar una mesa
        </h2>
    </x-slot>

    <div class="py-12">
        {{-- Todo lo que necesita la página viaja en `data-config`; reserve-map-2d.js lo lee y dibuja. --}}
        <div id="reserve-map" data-config="{{ json_encode($configuracion, JSON_THROW_ON_ERROR) }}"
             class="mx-auto grid max-w-7xl grid-cols-1 gap-6 px-4 sm:px-6 lg:grid-cols-[minmax(0,1fr)_21rem] lg:grid-rows-[auto_1fr] lg:items-start lg:px-8">

            {{-- En el computador: el mapa a la izquierda y a la derecha el día, el turno, las personas y la mesa elegida.
                 En el celular se apilan en este orden: primero se elige el día, luego el mapa y al final la mesa. --}}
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
                    {{-- «Ambos pisos» muestra los dos a la vez (en el 3D, el edificio completo). --}}
                    <button type="button" data-piso="ambos" aria-pressed="false" class="btn btn-secondary">
                        Ambos pisos
                        <span data-libres="ambos" class="ms-1 text-xs opacity-75"></span>
                    </button>
                    @foreach ($configuracion['salon']['pisos'] as $numero => $piso)
                        <button type="button" data-piso="{{ $numero }}" aria-pressed="false"
                                class="btn btn-secondary">
                            Piso {{ $numero }}
                            <span data-libres="{{ $numero }}" class="ms-1 text-xs opacity-75"></span>
                        </button>
                    @endforeach
                    <span data-nombre-piso class="text-sm text-muted"></span>

                    {{-- 3D o lista. Sin WebGL (o sin JavaScript) estos botones no aparecen y queda la lista. --}}
                    <div data-vistas class="ms-auto hidden items-center gap-1" role="group" aria-label="Vista">
                        <button type="button" data-vista="3d" aria-pressed="false" class="btn btn-secondary">3D</button>
                        <button type="button" data-vista="lista" aria-pressed="false" class="btn btn-secondary">Lista</button>
                    </div>
                </div>

                <p data-aviso="plano" role="status" class="hidden text-sm font-medium"></p>
                {{-- Avisos de la vista 3D (no se borran con las consultas del plano). --}}
                <p data-aviso="vista" role="status" class="hidden text-sm font-medium"></p>

                {{-- La lista de mesas por piso: la dibuja reserve-map-2d.js. Es la vista cuando no hay WebGL y la del teclado. --}}
                <div data-vista-lista>
                    <div data-lista class="space-y-6"></div>
                </div>

                {{-- El mapa 3D (T18): lo dibuja map3d.js dentro de [data-mapa3d] con las mismas mesas de la lista. --}}
                <div data-vista-3d class="hidden space-y-2">
                    <div class="relative">
                        <div data-mapa3d class="mapa-noche relative h-[30rem] w-full overflow-hidden rounded-md sm:h-[38rem] lg:h-[44rem]"></div>
                        <button type="button" data-centrar class="boton-noche absolute end-2 top-2">Ver todo el salón</button>
                    </div>
                    <p class="text-xs text-muted">Arrastra para girar el salón, pellizca o usa la rueda para acercarte y toca una mesa libre para elegirla. Con teclado o lector de pantalla, elige la mesa en la vista «Lista».</p>
                </div>

                <ul data-leyenda class="flex flex-wrap gap-2" aria-label="Cómo se lee el plano"></ul>
            </div>


            <div class="tarjeta space-y-3 p-4 sm:p-6 lg:col-start-2 lg:row-start-2">
                <p data-panel-ayuda class="text-sm text-muted">Toca una mesa libre para reservarla.</p>

                <div data-panel class="hidden flex-col gap-4">
                    <div>
                        <h3 data-panel-titulo class="titulo text-2xl text-fg"></h3>
                        <p data-panel-detalle class="mt-1 text-sm text-muted"></p>
                    </div>
                    <x-primary-button type="button" data-reservar class="w-full">Reservar esta mesa</x-primary-button>
                </div>

                <p data-aviso="reserva" role="status" class="hidden text-sm font-medium"></p>

                {{-- Lista de espera: reserve-map-2d.js solo la muestra cuando el turno está lleno para el grupo elegido
                     (o cuando el cliente ya está anotado). --}}
                <div data-espera class="hidden flex-col gap-3 border-t border-line pt-3">
                    {{-- role="status": al anotarse o salir se oculta el botón pulsado, y este texto es lo que anuncia el lector de pantalla. --}}
                    <p data-espera-texto role="status" class="text-sm text-fg"></p>
                    <button type="button" data-espera-unir class="btn btn-secondary hidden">Avisarme si se libera</button>
                    <button type="button" data-espera-salir class="btn btn-secondary hidden">Salir de la lista</button>
                    <p data-aviso="espera" role="status" class="hidden text-sm font-medium"></p>
                </div>
            </div>
        </div>
    </div>

    @vite('resources/js/reserve-map-2d.js')
</x-app-layout>
