{{-- Menú único de MesaViva: lo usan las páginas con sesión y las públicas (carta, inicio). --}}
@php
    $usuario = Auth::user();

    // [texto, ruta, patrón para marcar «estás aquí»]
    $enlaces = [];
    if ($usuario) {
        $enlaces[] = ['Inicio', 'dashboard', 'dashboard'];
        $enlaces[] = ['Reservar', 'reservar', 'reservar'];
        $enlaces[] = ['Mis reservas', 'reservas.index', 'reservas.index'];
    }
    $enlaces[] = ['Carta', 'menu', 'menu'];
    if ($usuario?->tieneRol('personal', 'administrador')) {
        $enlaces[] = ['Mesas de hoy', 'mesas.index', 'mesas.index'];
        if (config('mesaviva.pedidos')) {
            $enlaces[] = ['Cocina', 'cocina', 'cocina'];
        }
    }
    if ($usuario?->esAdministrador()) {
        $enlaces[] = ['Menú', 'admin.menu.index', 'admin.menu.*'];
        $enlaces[] = ['Local', 'admin.local.mesas.index', 'admin.local.*'];
        $enlaces[] = ['Reportes', 'reportes.index', 'reportes.index'];
    }
@endphp

<nav x-data="{ open: false }" class="border-b border-line bg-surface" aria-label="Principal">
    <div class="mx-auto flex h-16 max-w-7xl items-center gap-3 px-4 sm:px-6 lg:px-8">
        <a href="{{ $usuario ? route('dashboard') : url('/') }}" class="shrink-0 rounded-lg" aria-label="MesaViva, ir al inicio">
            <x-wordmark />
        </a>

        <div class="ms-4 hidden flex-1 items-center gap-1 lg:flex">
            @foreach ($enlaces as [$texto, $ruta, $patron])
                <x-nav-link :href="route($ruta)" :active="request()->routeIs($patron)">{{ $texto }}</x-nav-link>
            @endforeach
        </div>

        <div class="ms-auto flex items-center gap-2">
            <x-theme-toggle />

            @auth
                <div class="hidden lg:block">
                    <x-dropdown align="right" width="48">
                        <x-slot name="trigger">
                            <button type="button" class="inline-flex min-h-[2.75rem] items-center gap-1 rounded-lg px-3 text-sm font-medium text-fg hover:bg-surface2" aria-haspopup="menu">
                                <span>{{ $usuario->name }}</span>
                                <svg class="h-4 w-4 fill-current" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" aria-hidden="true">
                                    <path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" />
                                </svg>
                            </button>
                        </x-slot>

                        <x-slot name="content">
                            <x-dropdown-link :href="route('profile.edit')">Mi perfil</x-dropdown-link>

                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <x-dropdown-link :href="route('logout')" onclick="event.preventDefault(); this.closest('form').submit();">
                                    Cerrar sesión
                                </x-dropdown-link>
                            </form>
                        </x-slot>
                    </x-dropdown>
                </div>
            @else
                <div class="hidden items-center gap-2 lg:flex">
                    <a href="{{ route('login') }}" class="btn btn-secondary">Iniciar sesión</a>
                    <a href="{{ route('register') }}" class="btn btn-primary">Registrarse</a>
                </div>
            @endauth

            <button type="button" @click="open = ! open" :aria-expanded="open.toString()" aria-controls="menu-movil"
                    class="tema-btn lg:hidden">
                <svg class="h-5 w-5" stroke="currentColor" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                    <path x-show="! open" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                    <path x-show="open" style="display: none" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                </svg>
                <span class="sr-only">Abrir o cerrar el menú</span>
            </button>
        </div>
    </div>

    <div id="menu-movil" x-show="open" style="display: none" class="border-t border-line lg:hidden">
        <div class="space-y-1 px-4 py-3 sm:px-6">
            @foreach ($enlaces as [$texto, $ruta, $patron])
                <x-responsive-nav-link :href="route($ruta)" :active="request()->routeIs($patron)">{{ $texto }}</x-responsive-nav-link>
            @endforeach
        </div>

        <div class="border-t border-line px-4 py-3 sm:px-6">
            @auth
                <div class="px-3 pb-2">
                    <div class="font-medium text-fg">{{ $usuario->name }}</div>
                    <div class="text-sm text-muted">{{ $usuario->email }}</div>
                </div>

                <div class="space-y-1">
                    <x-responsive-nav-link :href="route('profile.edit')" :active="request()->routeIs('profile.edit')">Mi perfil</x-responsive-nav-link>

                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <x-responsive-nav-link :href="route('logout')" onclick="event.preventDefault(); this.closest('form').submit();">
                            Cerrar sesión
                        </x-responsive-nav-link>
                    </form>
                </div>
            @else
                <div class="flex flex-wrap gap-2">
                    <a href="{{ route('login') }}" class="btn btn-secondary flex-1">Iniciar sesión</a>
                    <a href="{{ route('register') }}" class="btn btn-primary flex-1">Registrarse</a>
                </div>
            @endauth
        </div>
    </div>
</nav>
