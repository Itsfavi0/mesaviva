@php
    $editando = $turno->exists;
@endphp

<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ $editando ? 'Editar el turno' : 'Nuevo turno' }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
                <form method="POST" class="max-w-xl space-y-6"
                      action="{{ $editando ? route('admin.local.turnos.update', $turno) : route('admin.local.turnos.store') }}"
                      x-data="{ enviando: false }" x-on:submit="enviando = true">
                    @csrf
                    @if ($editando)
                        @method('PUT')
                    @endif

                    <div>
                        <x-input-label for="nombre" value="Nombre" />
                        <x-text-input id="nombre" name="nombre" type="text" class="mt-1 block w-full" :value="old('nombre', $turno->nombre)" required maxlength="60" />
                        <x-input-error :messages="$errors->get('nombre')" class="mt-2" />
                    </div>

                    <div class="grid gap-6 sm:grid-cols-2">
                        <div>
                            <x-input-label for="hora_inicio" value="Hora de inicio" />
                            <x-text-input id="hora_inicio" name="hora_inicio" type="time" class="mt-1 block w-full" :value="old('hora_inicio', $turno->hora_inicio ? substr($turno->hora_inicio, 0, 5) : '')" required />
                            <x-input-error :messages="$errors->get('hora_inicio')" class="mt-2" />
                        </div>

                        <div>
                            <x-input-label for="hora_fin" value="Hora de fin" />
                            <x-text-input id="hora_fin" name="hora_fin" type="time" class="mt-1 block w-full" :value="old('hora_fin', $turno->hora_fin ? substr($turno->hora_fin, 0, 5) : '')" required />
                            <x-input-error :messages="$errors->get('hora_fin')" class="mt-2" />
                        </div>
                    </div>
                    <p class="-mt-3 text-sm text-gray-500">Un turno empieza y termina el mismo día: no puede cruzar la medianoche.</p>

                    <div>
                        <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                            <input type="checkbox" name="activo" value="1"
                                   class="rounded border-gray-300 text-indigo-600 shadow-sm focus:ring-indigo-500"
                                   @checked(old('activo', $turno->activo))>
                            Activo (se puede reservar)
                        </label>
                        <x-input-error :messages="$errors->get('activo')" class="mt-2" />
                    </div>

                    <div class="flex items-center gap-4">
                        <x-primary-button x-bind:disabled="enviando">{{ $editando ? 'Guardar cambios' : 'Crear turno' }}</x-primary-button>
                        <a href="{{ route('admin.local.turnos.index') }}" class="text-sm text-gray-600 hover:text-gray-900">Cancelar</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</x-app-layout>
