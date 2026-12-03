<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-4">
            <h2 class="titulo text-3xl text-fg">
                Local
            </h2>
            <a href="{{ route('admin.local.mesas.create') }}"
               class="btn btn-primary">
                Nueva mesa
            </a>
        </div>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            <div>
                @include('admin.local._pestanas')
            </div>

            <x-auth-session-status :status="session('status')" />

            @if (session('error'))
                <p class="font-medium text-sm text-ocupada">{{ session('error') }}</p>
            @endif

            @forelse ($pisos as $piso => $mesas)
                <div class="tarjeta p-4 sm:p-8">
                    <h3 class="titulo text-2xl text-fg">Piso {{ $piso }}</h3>

                    <ul class="mt-4 divide-y divide-line">
                        @foreach ($mesas as $mesa)
                            <li class="py-4 flex flex-col sm:flex-row sm:items-center gap-4">
                                <div class="min-w-0 flex-1">
                                    <p class="font-medium text-fg">
                                        Mesa {{ $mesa->numero }}
                                        <span class="font-normal text-muted">· {{ $mesa->zona->nombre }}</span>
                                        @unless ($mesa->activa)
                                            <span class="ms-2 inline-flex px-2.5 py-0.5 rounded-full text-xs font-semibold bg-surface2 text-fg">Desactivada</span>
                                        @endunless
                                    </p>
                                    <p class="text-sm text-muted">
                                        Para {{ $mesa->capacidad }} · admite {{ $mesa->rangoDePersonas() }} · {{ $mesa->forma }}
                                        · x {{ $mesa->pos_x }} m, z {{ $mesa->pos_z }} m
                                    </p>
                                </div>

                                <div class="flex flex-none items-center gap-2">
                                    <a href="{{ route('admin.local.mesas.edit', $mesa) }}"
                                       class="btn btn-secondary">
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
                <div class="tarjeta p-4 sm:p-8">
                    <p class="text-sm text-muted">Todavía no hay mesas. Crea la primera con «Nueva mesa».</p>
                </div>
            @endforelse
        </div>
    </div>
</x-app-layout>
