<x-app-layout>
    <x-slot name="header">
        <h2 class="titulo text-3xl text-fg">
            Local
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            <div>
                @include('admin.local._pestanas')
            </div>

            <x-auth-session-status :status="session('status')" />

            <div class="tarjeta p-4 sm:p-8">
                <h3 class="titulo text-2xl text-fg">Días de atención</h3>
                <p class="mt-1 text-sm text-muted">Marca los días en que el local abre. En un día cerrado no se aceptan reservas.</p>

                <form method="POST" action="{{ route('admin.local.dias.update') }}" class="mt-6 max-w-sm space-y-4"
                      x-data="{ enviando: false }" x-on:submit="enviando = true">
                    @csrf
                    @method('PUT')

                    <div class="space-y-3">
                        @foreach ($dias as $dia)
                            <label class="flex items-center gap-3 text-sm text-fg">
                                <input type="checkbox" name="abierto[{{ $dia->dia_semana }}]" value="1"
                                       class="rounded border-line-strong text-link shadow-sm focus:ring-focus"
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
