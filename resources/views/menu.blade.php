<x-public-layout titulo="Carta">
    <x-slot name="header">
        <h1 class="font-semibold text-xl text-gray-800 leading-tight">
            Nuestra carta
        </h1>
    </x-slot>

    <div class="py-8 sm:py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
            <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
                {{-- Es un formulario GET: el filtro queda en la dirección (?sin[]=3) y funciona sin JavaScript. --}}
                <form method="GET" action="{{ route('menu') }}">
                    <details @if ($hayFiltro) open @endif>
                        <summary class="cursor-pointer font-medium text-gray-900">
                            Filtrar por alérgenos
                            @if ($hayFiltro)
                                <span class="ms-2 text-sm font-normal text-gray-600">Sin: {{ $seleccionados->pluck('nombre')->implode(', ') }}</span>
                            @endif
                        </summary>

                        <p class="mt-3 text-sm text-gray-600">Marca lo que quieres evitar y ocultamos los platos que lo contienen.</p>

                        <div class="mt-3 grid grid-cols-2 gap-2 sm:grid-cols-4">
                            @foreach ($alergenos as $alergeno)
                                <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                                    <input type="checkbox" name="sin[]" value="{{ $alergeno->id }}" @checked($seleccionados->contains('id', $alergeno->id))
                                           class="rounded border-gray-300 text-indigo-600 shadow-sm focus:ring-indigo-500">
                                    {{ $alergeno->nombre }}
                                </label>
                            @endforeach
                        </div>

                        <div class="mt-4 flex items-center gap-4">
                            <x-primary-button>Aplicar filtro</x-primary-button>
                            @if ($hayFiltro)
                                <a href="{{ route('menu') }}" class="text-sm text-gray-600 hover:text-gray-900">Quitar filtros</a>
                            @endif
                        </div>
                    </details>
                </form>

                <p class="mt-4 text-xs text-gray-500">
                    Si tienes una alergia grave, avísale al personal al reservar. La carta puede cambiar.
                </p>
            </div>

            @forelse ($categorias as $categoria)
                <section class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
                    <h2 class="text-lg font-medium text-gray-900">{{ $categoria->nombre }}</h2>

                    <div class="mt-4 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                        @foreach ($categoria->platos as $plato)
                            <article class="flex flex-col overflow-hidden rounded-lg border border-gray-200">
                                @if ($plato->ruta_imagen)
                                    <img src="{{ asset($plato->ruta_imagen) }}" alt="Foto de {{ $plato->nombre }}"
                                         width="1200" height="655" loading="lazy"
                                         class="w-full aspect-video object-cover bg-gray-100">
                                @endif

                                <div class="flex flex-1 flex-col gap-2 p-4">
                                    <div class="flex items-start justify-between gap-3">
                                        <h3 class="font-medium text-gray-900">{{ $plato->nombre }}</h3>
                                        <p class="flex-none font-medium text-gray-900">S/ {{ number_format($plato->precio, 2) }}</p>
                                    </div>

                                    @if ($plato->descripcion)
                                        <p class="text-sm text-gray-600">{{ $plato->descripcion }}</p>
                                    @endif

                                    @if ($plato->alergenos->isNotEmpty())
                                        <p class="mt-auto pt-2 text-xs text-gray-500">Contiene: {{ $plato->alergenos->pluck('nombre')->sort()->implode(', ') }}</p>
                                    @endif
                                </div>
                            </article>
                        @endforeach
                    </div>
                </section>
            @empty
                <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
                    <p class="text-sm text-gray-600">
                        @if ($hayFiltro)
                            Ningún plato cumple con lo que elegiste. Prueba quitando algún alérgeno del filtro.
                        @else
                            Todavía no hay platos en la carta.
                        @endif
                    </p>
                </div>
            @endforelse
        </div>
    </div>
</x-public-layout>
