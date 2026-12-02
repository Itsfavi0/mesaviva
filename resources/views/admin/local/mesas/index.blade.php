<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-4">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                Local
            </h2>
            <a href="{{ route('admin.local.mesas.create') }}"
               class="inline-flex items-center px-4 py-2 bg-gray-800 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 transition ease-in-out duration-150">
                Nueva mesa
            </a>
        </div>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
            <div class="px-4 sm:px-0">
                @include('admin.local._pestanas')
            </div>

            <x-auth-session-status class="px-4 sm:px-0" :status="session('status')" />

            @if (session('error'))
                <p class="px-4 sm:px-0 font-medium text-sm text-red-600">{{ session('error') }}</p>
            @endif

            @forelse ($pisos as $piso => $mesas)
                <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
                    <h3 class="text-lg font-medium text-gray-900">Piso {{ $piso }}</h3>

                    <ul class="mt-4 divide-y divide-gray-200">
                        @foreach ($mesas as $mesa)
                            <li class="py-4 flex flex-col sm:flex-row sm:items-center gap-4">
                                <div class="min-w-0 flex-1">
                                    <p class="font-medium text-gray-900">
                                        Mesa {{ $mesa->numero }}
                                        <span class="font-normal text-gray-500">· {{ $mesa->zona->nombre }}</span>
                                        @unless ($mesa->activa)
                                            <span class="ms-2 inline-flex px-2.5 py-0.5 rounded-full text-xs font-semibold bg-gray-200 text-gray-800">Desactivada</span>
                                        @endunless
                                    </p>
                                    <p class="text-sm text-gray-600">
                                        Para {{ $mesa->capacidad }} · admite {{ $mesa->rangoDePersonas() }} · {{ $mesa->forma }}
                                        · x {{ $mesa->pos_x }} m, z {{ $mesa->pos_z }} m
                                    </p>
                                </div>

                                <div class="flex flex-none items-center gap-2">
                                    <a href="{{ route('admin.local.mesas.edit', $mesa) }}"
                                       class="inline-flex items-center px-4 py-2 bg-white border border-gray-300 rounded-md font-semibold text-xs text-gray-700 uppercase tracking-widest shadow-sm hover:bg-gray-50">
                                        Editar
                                    </a>
                                    <form method="POST" action="{{ route('admin.local.mesas.destroy', $mesa) }}"
                                          onsubmit="return confirm(@js('¿Borrar la mesa '.$mesa->numero.'?'))">
                                        @csrf
                                        @method('DELETE')
                                        <x-danger-button>Borrar</x-danger-button>
                                    </form>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @empty
                <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
                    <p class="text-sm text-gray-600">Todavía no hay mesas. Crea la primera con «Nueva mesa».</p>
                </div>
            @endforelse
        </div>
    </div>
</x-app-layout>
