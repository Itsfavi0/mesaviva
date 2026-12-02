@php
    $editando = $plato->exists;
    $alergenosMarcados = collect(old('alergenos', $plato->alergenos->pluck('id')->all()))->map(fn ($id) => (int) $id);
@endphp

<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ $editando ? 'Editar plato' : 'Nuevo plato' }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
                <form method="POST" enctype="multipart/form-data" class="max-w-xl space-y-6"
                      action="{{ $editando ? route('admin.menu.platos.update', $plato) : route('admin.menu.platos.store') }}"
                      x-data="{ enviando: false }" x-on:submit="enviando = true">
                    @csrf
                    @if ($editando)
                        @method('PUT')
                    @endif

                    <div>
                        <x-input-label for="categoria_id" value="Categoría" />
                        <select id="categoria_id" name="categoria_id" required
                                class="mt-1 block w-full border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm">
                            <option value="">Elige una categoría</option>
                            @foreach ($categorias as $categoria)
                                <option value="{{ $categoria->id }}" @selected((int) old('categoria_id', $plato->categoria_id) === $categoria->id)>
                                    {{ $categoria->nombre }}
                                </option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('categoria_id')" class="mt-2" />
                    </div>

                    <div>
                        <x-input-label for="nombre" value="Nombre" />
                        <x-text-input id="nombre" name="nombre" type="text" class="mt-1 block w-full" :value="old('nombre', $plato->nombre)" required maxlength="100" />
                        <x-input-error :messages="$errors->get('nombre')" class="mt-2" />
                    </div>

                    <div>
                        <x-input-label for="descripcion" value="Descripción" />
                        <textarea id="descripcion" name="descripcion" rows="3" maxlength="1000"
                                  class="mt-1 block w-full border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm">{{ old('descripcion', $plato->descripcion) }}</textarea>
                        <x-input-error :messages="$errors->get('descripcion')" class="mt-2" />
                    </div>

                    <div>
                        <x-input-label for="precio" value="Precio (S/)" />
                        <x-text-input id="precio" name="precio" type="number" step="0.01" min="0" max="99999.99" class="mt-1 block w-40" :value="old('precio', $plato->precio)" required />
                        <x-input-error :messages="$errors->get('precio')" class="mt-2" />
                    </div>

                    <div>
                        <x-input-label for="imagen" value="Foto" />
                        @if ($plato->ruta_imagen)
                            <img src="{{ asset($plato->ruta_imagen) }}" alt="Foto actual de {{ $plato->nombre }}" class="mt-2 h-24 w-44 rounded-md object-cover bg-gray-100">
                            <p class="mt-1 text-sm text-gray-500">Si eliges otra foto, reemplaza a esta.</p>
                        @endif
                        <input id="imagen" name="imagen" type="file" accept="image/jpeg,image/png,image/webp"
                               class="mt-2 block w-full text-sm text-gray-700">
                        <p class="mt-1 text-sm text-gray-500">JPG, PNG o WebP, hasta 4 MB. Mejor si es apaisada.</p>
                        <x-input-error :messages="$errors->get('imagen')" class="mt-2" />
                    </div>

                    <fieldset>
                        <legend class="font-medium text-sm text-gray-700">Alérgenos</legend>
                        <div class="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-3">
                            @foreach ($alergenos as $alergeno)
                                <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                                    <input type="checkbox" name="alergenos[]" value="{{ $alergeno->id }}"
                                           class="rounded border-gray-300 text-indigo-600 shadow-sm focus:ring-indigo-500"
                                           @checked($alergenosMarcados->contains($alergeno->id))>
                                    {{ $alergeno->nombre }}
                                </label>
                            @endforeach
                        </div>
                        <x-input-error :messages="$errors->get('alergenos.*')" class="mt-2" />
                    </fieldset>

                    <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                        <input type="checkbox" name="disponible" value="1"
                               class="rounded border-gray-300 text-indigo-600 shadow-sm focus:ring-indigo-500"
                               @checked(old('disponible', $plato->disponible))>
                        Disponible en la carta
                    </label>

                    <div class="flex items-center gap-4">
                        <x-primary-button x-bind:disabled="enviando">{{ $editando ? 'Guardar cambios' : 'Crear plato' }}</x-primary-button>
                        <a href="{{ route('admin.menu.index') }}" class="text-sm text-gray-600 hover:text-gray-900">Cancelar</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</x-app-layout>
