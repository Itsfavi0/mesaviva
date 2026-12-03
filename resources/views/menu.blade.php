<x-public-layout titulo="Carta">
    <x-slot name="header">
        <h1 class="titulo text-3xl text-fg">
            Nuestra carta
        </h1>
    </x-slot>

    <div class="py-8 sm:py-12">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            <div class="tarjeta p-4 sm:p-8">
                {{-- Es un formulario GET: el filtro queda en la dirección (?sin[]=3) y funciona sin JavaScript. --}}
                <form method="GET" action="{{ route('menu') }}">
                    <details @if ($hayFiltro) open @endif>
                        <summary class="cursor-pointer font-medium text-fg">
                            Filtrar por alérgenos
                            @if ($hayFiltro)
                                <span class="ms-2 text-sm font-normal text-muted">Sin: {{ $seleccionados->pluck('nombre')->implode(', ') }}</span>
                            @endif
                        </summary>

                        <p class="mt-3 text-sm text-muted">Marca lo que quieres evitar y ocultamos los platos que lo contienen.</p>

                        <div class="mt-3 grid grid-cols-2 gap-2 sm:grid-cols-4">
                            @foreach ($alergenos as $alergeno)
                                <label class="inline-flex items-center gap-2 text-sm text-fg">
                                    <input type="checkbox" name="sin[]" value="{{ $alergeno->id }}" @checked($seleccionados->contains('id', $alergeno->id))
                                           class="rounded border-line-strong text-link shadow-sm focus:ring-focus">
                                    {{ $alergeno->nombre }}
                                </label>
                            @endforeach
                        </div>

                        <div class="mt-4 flex items-center gap-4">
                            <x-primary-button>Aplicar filtro</x-primary-button>
                            @if ($hayFiltro)
                                <a href="{{ route('menu') }}" class="text-sm text-muted hover:text-fg">Quitar filtros</a>
                            @endif
                        </div>
                    </details>
                </form>

                <p class="mt-4 text-xs text-muted">
                    Si tienes una alergia grave, avísale al personal al reservar. La carta puede cambiar.
                </p>
            </div>

            @forelse ($categorias as $categoria)
                <section class="tarjeta p-4 sm:p-8">
                    <h2 class="titulo text-2xl text-fg">{{ $categoria->nombre }}</h2>

                    <div class="mt-4 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                        @foreach ($categoria->platos as $plato)
                            <article class="flex flex-col overflow-hidden rounded-lg border border-line">
                                @if ($plato->ruta_imagen)
                                    <img src="{{ asset($plato->ruta_imagen) }}" alt="Foto de {{ $plato->nombre }}"
                                         width="1200" height="655" loading="lazy"
                                         class="w-full aspect-video object-cover bg-surface2">
                                @endif

                                <div class="flex flex-1 flex-col gap-2 p-4">
                                    <div class="flex items-start justify-between gap-3">
                                        <h3 class="font-medium text-fg">{{ $plato->nombre }}</h3>
                                        <p class="flex-none font-medium text-fg">S/ {{ number_format($plato->precio, 2) }}</p>
                                    </div>

                                    @if ($plato->descripcion)
                                        <p class="text-sm text-muted">{{ $plato->descripcion }}</p>
                                    @endif

                                    @if ($plato->alergenos->isNotEmpty())
                                        <p class="mt-auto pt-2 text-xs text-muted">Contiene: {{ $plato->alergenos->pluck('nombre')->sort()->implode(', ') }}</p>
                                    @endif
                                </div>
                            </article>
                        @endforeach
                    </div>
                </section>
            @empty
                <div class="tarjeta p-4 sm:p-8">
                    <p class="text-sm text-muted">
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
