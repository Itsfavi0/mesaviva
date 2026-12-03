<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            Cocina
        </h2>
    </x-slot>

    <div class="py-12">
        {{-- Todo lo que necesita la pantalla viaja en `data-config`; kitchen.js lo lee y dibuja las tarjetas. --}}
        <div id="kitchen" data-config="{{ json_encode($configuracion, JSON_THROW_ON_ERROR) }}"
             class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">

            <div class="px-4 sm:px-0 space-y-2">
                {{-- aria-live: el lector de pantalla avisa cuando cambia la cantidad de pedidos. --}}
                <p data-contador aria-live="polite" class="text-sm text-gray-600"></p>
                <p data-aviso role="alert" class="hidden text-sm font-medium"></p>
            </div>

            <div data-lista class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3"></div>

            <div data-vacio class="hidden p-4 sm:p-8 bg-white shadow sm:rounded-lg">
                <p class="text-sm text-gray-600">No hay pedidos abiertos. Esta pantalla se actualiza sola cada 10 segundos.</p>
            </div>
        </div>
    </div>

    @vite('resources/js/kitchen.js')
</x-app-layout>
