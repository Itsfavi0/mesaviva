@php
    $editando = $mesa->exists;
@endphp

<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ $editando ? 'Editar la mesa '.$mesa->numero : 'Nueva mesa' }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
                <form method="POST" class="max-w-xl space-y-6"
                      action="{{ $editando ? route('admin.local.mesas.update', $mesa) : route('admin.local.mesas.store') }}"
                      x-data="{ enviando: false }" x-on:submit="enviando = true">
                    @csrf
                    @if ($editando)
                        @method('PUT')
                    @endif

                    <div class="grid gap-6 sm:grid-cols-2">
                        <div>
                            <x-input-label for="numero" value="Número de mesa" />
                            <x-text-input id="numero" name="numero" type="number" min="1" class="mt-1 block w-full" :value="old('numero', $mesa->numero)" required />
                            <x-input-error :messages="$errors->get('numero')" class="mt-2" />
                        </div>

                        <div>
                            <x-input-label for="piso" value="Piso" />
                            <select id="piso" name="piso" required class="mt-1 block w-full border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm">
                                @foreach ([1, 2] as $piso)
                                    <option value="{{ $piso }}" @selected((int) old('piso', $mesa->piso) === $piso)>Piso {{ $piso }}</option>
                                @endforeach
                            </select>
                            <x-input-error :messages="$errors->get('piso')" class="mt-2" />
                        </div>
                    </div>

                    <div>
                        <x-input-label for="zona_id" value="Zona" />
                        <select id="zona_id" name="zona_id" required class="mt-1 block w-full border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm">
                            <option value="">Elige una zona</option>
                            @foreach ($zonas as $zona)
                                <option value="{{ $zona->id }}" @selected((int) old('zona_id', $mesa->zona_id) === $zona->id)>{{ $zona->nombre }}</option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('zona_id')" class="mt-2" />
                    </div>

                    <div class="grid gap-6 sm:grid-cols-2">
                        <div>
                            <x-input-label for="capacidad" value="Capacidad (1 a 8 personas)" />
                            <x-text-input id="capacidad" name="capacidad" type="number" min="1" max="8" class="mt-1 block w-full" :value="old('capacidad', $mesa->capacidad)" required />
                            <p class="mt-1 text-sm text-gray-500">La mesa admite grupos desde su capacidad menos 1 hasta su capacidad.</p>
                            <x-input-error :messages="$errors->get('capacidad')" class="mt-2" />
                        </div>

                        <div>
                            <x-input-label for="forma" value="Forma" />
                            <select id="forma" name="forma" required class="mt-1 block w-full border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm">
                                @foreach (['redonda', 'cuadrada', 'rectangular'] as $forma)
                                    <option value="{{ $forma }}" @selected(old('forma', $mesa->forma) === $forma)>{{ $forma }}</option>
                                @endforeach
                            </select>
                            <x-input-error :messages="$errors->get('forma')" class="mt-2" />
                        </div>
                    </div>

                    <div class="grid gap-6 sm:grid-cols-2">
                        <div>
                            <x-input-label for="pos_x" value="Posición x (metros)" />
                            <x-text-input id="pos_x" name="pos_x" type="number" step="0.01" min="0" max="{{ config('salon.ancho') }}" class="mt-1 block w-full" :value="old('pos_x', $mesa->pos_x)" required />
                            <x-input-error :messages="$errors->get('pos_x')" class="mt-2" />
                        </div>

                        <div>
                            <x-input-label for="pos_z" value="Posición z (metros)" />
                            <x-text-input id="pos_z" name="pos_z" type="number" step="0.01" min="0" max="{{ config('salon.fondo') }}" class="mt-1 block w-full" :value="old('pos_z', $mesa->pos_z)" required />
                            <x-input-error :messages="$errors->get('pos_z')" class="mt-2" />
                        </div>
                    </div>
                    <p class="-mt-3 text-sm text-gray-500">Se miden desde la esquina superior izquierda del salón: x crece hacia la derecha y z hacia abajo.</p>

                    <div>
                        <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                            <input type="checkbox" name="activa" value="1"
                                   class="rounded border-gray-300 text-indigo-600 shadow-sm focus:ring-indigo-500"
                                   @checked(old('activa', $mesa->activa))>
                            Activa (se puede reservar)
                        </label>
                        <x-input-error :messages="$errors->get('activa')" class="mt-2" />
                    </div>

                    <div class="flex items-center gap-4">
                        <x-primary-button x-bind:disabled="enviando">{{ $editando ? 'Guardar cambios' : 'Crear mesa' }}</x-primary-button>
                        <a href="{{ route('admin.local.mesas.index') }}" class="text-sm text-gray-600 hover:text-gray-900">Cancelar</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</x-app-layout>
