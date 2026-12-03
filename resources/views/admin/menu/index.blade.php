<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-4">
            <h2 class="titulo text-3xl text-fg">
                Menú
            </h2>
            <a href="{{ route('admin.menu.platos.create') }}"
               class="btn btn-primary">
                Nuevo plato
            </a>
        </div>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            <x-auth-session-status :status="session('status')" />

            @if (session('error'))
                <p class="font-medium text-sm text-ocupada">{{ session('error') }}</p>
            @endif

            @foreach ($categorias as $categoria)
                <div class="tarjeta p-4 sm:p-8">
                    <div class="flex flex-wrap items-start justify-between gap-4">
                        <div>
                            <h3 class="titulo text-2xl text-fg">{{ $categoria->nombre }}</h3>
                            <p class="text-sm text-muted">Orden {{ $categoria->orden }}</p>
                        </div>

                        <div class="flex flex-wrap items-center gap-3">
                            {{-- Los errores de editar esta categoría viajan en su propia «bolsa» (categoria{id}), así no salen en «Nueva categoría». --}}
                            @php($bolsa = 'categoria'.$categoria->id)
                            @php($conError = $errors->hasBag($bolsa))
                            <details class="text-sm" @if ($conError) open @endif>
                                <summary class="cursor-pointer text-link hover:text-primary-hover">Editar categoría</summary>
                                <form method="POST" action="{{ route('admin.menu.categorias.update', $categoria) }}" class="mt-3 flex flex-wrap items-end gap-3">
                                    @csrf
                                    @method('PUT')
                                    <div>
                                        <x-input-label :for="'nombre-'.$categoria->id" value="Nombre" />
                                        <x-text-input :id="'nombre-'.$categoria->id" name="nombre" type="text" class="mt-1 block" :value="$conError ? old('nombre') : $categoria->nombre" required />
                                        <x-input-error :messages="$errors->getBag($bolsa)->get('nombre')" class="mt-2" />
                                    </div>
                                    <div>
                                        <x-input-label :for="'orden-'.$categoria->id" value="Orden" />
                                        <x-text-input :id="'orden-'.$categoria->id" name="orden" type="number" min="0" class="mt-1 block w-24" :value="$conError ? old('orden') : $categoria->orden" required />
                                        <x-input-error :messages="$errors->getBag($bolsa)->get('orden')" class="mt-2" />
                                    </div>
                                    <x-primary-button>Guardar</x-primary-button>
                                </form>
                            </details>

                            <form method="POST" action="{{ route('admin.menu.categorias.destroy', $categoria) }}"
                                  onsubmit="return confirm(@js('¿Borrar la categoría '.$categoria->nombre.'?'))">
                                @csrf
                                @method('DELETE')
                                <x-secondary-button type="submit">Borrar categoría</x-secondary-button>
                            </form>
                        </div>
                    </div>

                    @if ($categoria->platos->isEmpty())
                        <p class="mt-4 text-sm text-muted">Esta categoría todavía no tiene platos.</p>
                    @else
                        <ul class="mt-4 divide-y divide-line">
                            @foreach ($categoria->platos as $plato)
                                <li class="py-4 flex flex-col sm:flex-row sm:items-center gap-4">
                                    @if ($plato->ruta_imagen)
                                        <img src="{{ asset($plato->ruta_imagen) }}" alt="Foto de {{ $plato->nombre }}"
                                             class="h-20 w-36 flex-none rounded-md object-cover bg-surface2" loading="lazy">
                                    @else
                                        <div class="h-20 w-36 flex-none rounded-md bg-surface2 flex items-center justify-center text-xs text-muted">Sin foto</div>
                                    @endif

                                    <div class="min-w-0 flex-1">
                                        <p class="font-medium text-fg">{{ $plato->nombre }}</p>
                                        <p class="text-sm text-muted">{{ $plato->descripcion }}</p>
                                        <p class="mt-1 text-sm text-fg">
                                            S/ {{ number_format($plato->precio, 2) }}
                                            @unless ($plato->disponible)
                                                <span class="ms-2 inline-flex px-2.5 py-0.5 rounded-full text-xs font-semibold bg-surface2 text-fg">No disponible</span>
                                            @endunless
                                        </p>
                                        @if ($plato->alergenos->isNotEmpty())
                                            <p class="mt-1 text-xs text-muted">Alérgenos: {{ $plato->alergenos->pluck('nombre')->implode(', ') }}</p>
                                        @endif
                                    </div>

                                    <div class="flex flex-none items-center gap-2">
                                        <a href="{{ route('admin.menu.platos.edit', $plato) }}"
                                           class="btn btn-secondary">
                                            Editar
                                        </a>
                                        <form method="POST" action="{{ route('admin.menu.platos.destroy', $plato) }}"
                                              onsubmit="return confirm(@js('¿Quitar «'.$plato->nombre.'» del menú?'))">
                                            @csrf
                                            @method('DELETE')
                                            <x-danger-button>Eliminar</x-danger-button>
                                        </form>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            @endforeach

            <div class="tarjeta p-4 sm:p-8">
                <h3 class="titulo text-2xl text-fg">Nueva categoría</h3>

                <form method="POST" action="{{ route('admin.menu.categorias.store') }}" class="mt-4 flex flex-wrap items-end gap-3">
                    @csrf
                    <div>
                        <x-input-label for="categoria-nombre" value="Nombre" />
                        <x-text-input id="categoria-nombre" name="nombre" type="text" class="mt-1 block" :value="old('nombre')" required />
                        <x-input-error :messages="$errors->get('nombre')" class="mt-2" />
                    </div>
                    <div>
                        <x-input-label for="categoria-orden" value="Orden" />
                        <x-text-input id="categoria-orden" name="orden" type="number" min="0" class="mt-1 block w-24" :value="old('orden', $categorias->max('orden') + 1)" required />
                        <x-input-error :messages="$errors->get('orden')" class="mt-2" />
                    </div>
                    <x-primary-button>Crear categoría</x-primary-button>
                </form>
            </div>
        </div>
    </div>
</x-app-layout>
