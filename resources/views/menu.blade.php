<x-public-layout titulo="Carta">
    <x-slot name="header">
        <h1 class="titulo text-3xl text-fg">
            Nuestra carta
        </h1>
    </x-slot>

    @php
        // El carrito solo existe para quien puede pedir y tiene a dónde pedir (una mesa sentada o reservas abiertas hoy).
        $puedePedir = $pedido !== null && $pedido['reservas'] !== [];
    @endphp

    <div class="py-8 sm:py-12 {{ $puedePedir ? 'pb-40' : '' }}" @if ($puedePedir) x-data="carrito(@js($pedido))" data-carrito @endif>
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            @if ($avisoPedido)
                <div class="tarjeta flex items-center gap-4 p-4 sm:p-6">
                    <span class="punto punto-apartada text-apartada" aria-hidden="true"></span>
                    <p class="text-sm text-fg">Tienes una reserva para hoy. Podrás pedir desde aquí cuando te sienten en tu mesa.</p>
                </div>
            @endif

            @if ($pedido !== null && ! $puedePedir)
                <div class="tarjeta p-4 sm:p-6">
                    <p class="text-sm text-fg">No hay reservas abiertas hoy para cargar pedidos.</p>
                </div>
            @endif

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

                                    @if ($puedePedir)
                                        <button type="button" class="btn btn-secondary mt-2 w-full"
                                                @click="agregar(@js(['id' => $plato->id, 'nombre' => $plato->nombre, 'precio' => (float) $plato->precio]))">
                                            Agregar
                                        </button>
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

        @if ($puedePedir)
            {{-- El pedido: una barra fija abajo que se abre en un panel. El estado vive en resources/js/carrito.js. --}}
            <section class="fixed inset-x-0 bottom-0 z-30 border-t border-line-strong bg-surface shadow-[0_-10px_30px_-18px_rgba(0,0,0,0.5)]"
                     aria-label="Tu pedido" x-cloak x-show="items.length > 0 || rondas.length > 0 || mensaje !== null">
                <div class="mx-auto max-w-3xl px-4 sm:px-6">
                    <button type="button" class="flex min-h-[3.25rem] w-full items-center justify-between gap-3 py-2 text-start"
                            x-ref="barra" @click="abierto = ! abierto" :aria-expanded="abierto ? 'true' : 'false'" aria-controls="panel-pedido" aria-expanded="false">
                        <span class="titulo text-xl text-fg">
                            <span x-show="items.length > 0" x-text="`Tu pedido · ${cantidadTotal} ${cantidadTotal === 1 ? 'plato' : 'platos'} · ${dinero(total)}`"></span>
                            <span x-show="items.length === 0" x-text="`Tus pedidos · ${rondas.length} ${rondas.length === 1 ? 'ronda' : 'rondas'}`"></span>
                        </span>
                        <span class="text-sm font-medium text-link" x-text="abierto ? 'Ocultar' : 'Ver'"></span>
                    </button>

                    {{-- El aviso vive fuera del panel: se ve (y un lector de pantalla lo anuncia) aunque el panel esté cerrado. --}}
                    <p class="pb-2 text-sm font-medium" role="status" aria-live="polite" x-show="mensaje !== null" x-text="mensaje"
                       :class="{ 'text-libre': tipoMensaje === 'ok', 'text-ocupada': tipoMensaje === 'error', 'text-muted': tipoMensaje === 'info' }"></p>

                    <div id="panel-pedido" x-show="abierto" class="pb-4">
                        <div class="max-h-[45vh] space-y-5 overflow-y-auto pb-3">
                        {{-- El personal elige a qué mesa carga el pedido; el cliente tiene la suya fija. --}}
                        <div x-show="modo === 'personal'">
                            <label for="reserva-pedido" class="block text-sm font-medium text-fg">Mesa</label>
                            <select id="reserva-pedido" x-model="reservaId" :disabled="enviando"
                                    class="mt-1 block min-h-[2.75rem] w-full rounded-lg border-line-strong shadow-sm focus:border-focus focus:ring-focus">
                                <option value="">Elige la mesa</option>
                                <template x-for="reserva in reservas" :key="reserva.id">
                                    <option :value="String(reserva.id)" x-text="`${reserva.etiqueta} (${reserva.estado})`"></option>
                                </template>
                            </select>
                        </div>
                        <p class="text-sm text-muted" x-show="modo === 'cliente'" x-text="`Tu mesa: ${reservas[0].etiqueta}`"></p>

                        <ul class="divide-y divide-line" x-show="items.length > 0">
                            <template x-for="item in items" :key="item.id">
                                <li class="space-y-2 py-3">
                                    <div class="flex items-start justify-between gap-3">
                                        <p class="font-medium text-fg" x-text="item.nombre"></p>
                                        <p class="flex-none text-sm text-muted" x-text="dinero(item.precio * item.cantidad)"></p>
                                    </div>
                                    <div class="flex flex-wrap items-center gap-3">
                                        <div class="inline-flex items-center rounded-lg border border-line-strong">
                                            <button type="button" class="min-h-[2.75rem] min-w-[2.75rem] text-lg" :aria-label="`Quitar una unidad de ${item.nombre}`" @click="cambiar(item, -1)" :disabled="item.cantidad <= 1">−</button>
                                            <span class="min-w-[2rem] text-center font-medium" x-text="item.cantidad" aria-live="polite"></span>
                                            <button type="button" class="min-h-[2.75rem] min-w-[2.75rem] text-lg" :aria-label="`Agregar una unidad de ${item.nombre}`" @click="cambiar(item, 1)" :disabled="item.cantidad >= CANTIDAD_MAXIMA">+</button>
                                        </div>
                                        <button type="button" class="min-h-[2.75rem] px-2 text-sm text-muted underline underline-offset-4 hover:text-fg" @click="quitar(item)" :aria-label="`Quitar ${item.nombre} del pedido`">Quitar</button>
                                    </div>
                                    <label class="block">
                                        <span class="sr-only" x-text="`Nota para la cocina sobre ${item.nombre}`"></span>
                                        <input type="text" x-model="item.notas" :maxlength="LARGO_MAXIMO_NOTA" placeholder="Nota para la cocina (sin ají, alergias…)"
                                               class="block min-h-[2.75rem] w-full rounded-lg border-line-strong text-sm shadow-sm focus:border-focus focus:ring-focus">
                                    </label>
                                </li>
                            </template>
                        </ul>

                        {{-- Las rondas que ya se enviaron y cómo van en la cocina. --}}
                        <div x-show="rondas.length > 0" class="space-y-2 border-t border-line pt-4">
                            <h2 class="titulo text-xl text-fg">Lo que ya pediste</h2>
                            <ul class="space-y-2">
                                <template x-for="ronda in rondas" :key="ronda.id">
                                    <li class="rounded-lg border border-line p-3">
                                        <div class="flex flex-wrap items-center justify-between gap-2">
                                            <p class="font-medium text-fg" x-text="`Ronda ${ronda.ronda} · ${ronda.hora}`"></p>
                                            <span :class="estilo(ronda.estado.codigo)" x-text="ronda.estado.etiqueta"></span>
                                        </div>
                                        <p class="mt-1 text-sm text-muted" x-text="resumen(ronda)"></p>
                                        <p class="mt-1 text-sm text-fg" x-text="dinero(ronda.total)"></p>
                                    </li>
                                </template>
                            </ul>
                        </div>
                        </div>

                        {{-- El aviso y el botón de enviar quedan fuera de la zona con scroll: siempre se ven. --}}
                        <div class="space-y-3 border-t border-line pt-3">
                            <button type="button" class="btn btn-primary w-full" @click="enviar()" :disabled="! puedeEnviar" x-show="items.length > 0">
                                <span x-text="enviando ? 'Enviando…' : (modo === 'personal' && reservaElegida ? `Enviar a la cocina · ${reservaElegida.etiqueta}` : 'Enviar a la cocina')"></span>
                            </button>

                        </div>
                    </div>
                </div>
            </section>
        @endif
    </div>
</x-public-layout>
