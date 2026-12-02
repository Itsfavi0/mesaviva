<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            Local
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
            <div class="px-4 sm:px-0">
                @include('admin.local._pestanas')
            </div>

            <x-auth-session-status class="px-4 sm:px-0" :status="session('status')" />

            <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
                <h3 class="text-lg font-medium text-gray-900">Días de atención</h3>
                <p class="mt-1 text-sm text-gray-600">Marca los días en que el local abre. En un día cerrado no se aceptan reservas.</p>

                <form method="POST" action="{{ route('admin.local.dias.update') }}" class="mt-6 max-w-sm space-y-4"
                      x-data="{ enviando: false }" x-on:submit="enviando = true">
                    @csrf
                    @method('PUT')

                    <div class="space-y-3">
                        @foreach ($dias as $dia)
                            <label class="flex items-center gap-3 text-sm text-gray-700">
                                <input type="checkbox" name="abierto[{{ $dia->dia_semana }}]" value="1"
                                       class="rounded border-gray-300 text-indigo-600 shadow-sm focus:ring-indigo-500"
                                       @checked(old('abierto') !== null ? old('abierto.'.$dia->dia_semana) : $dia->abierto)>
                                {{ ucfirst($dia->nombre()) }}
                            </label>
                        @endforeach
                    </div>

                    <x-input-error :messages="$errors->get('abierto')" class="mt-2" />

                    <x-primary-button x-bind:disabled="enviando">Guardar días</x-primary-button>
                </form>
            </div>
        </div>
    </div>
</x-app-layout>
