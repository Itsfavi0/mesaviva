<x-app-layout titulo="Ticket de la mesa {{ $reserva->mesa->numero }}">
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="titulo text-3xl text-fg">
                Cuenta de la mesa {{ $reserva->mesa->numero }}
            </h2>
            <a href="{{ route('mesas.index', ['turno_id' => $reserva->turno_id]) }}" class="btn btn-secondary">Volver a Mesas de hoy</a>
        </div>
    </x-slot>

    <div class="py-12 print:py-0">
        <div class="max-w-2xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            <div class="print:hidden space-y-2">
                <x-auth-session-status :status="session('status')" />
                @if (session('error'))
                    <p role="alert" class="font-medium text-sm text-ocupada">{{ session('error') }}</p>
                @endif
            </div>

            {{-- El ticket: lo único que sale al imprimir. --}}
            <article class="ticket-papel tarjeta p-6 sm:p-8 space-y-6" aria-labelledby="ticket-titulo">
                <header class="text-center space-y-1">
                    <p id="ticket-titulo" class="titulo text-3xl text-fg">MesaViva</p>
                    <p class="text-sm text-muted">Ticket de consumo</p>
                </header>

                <dl class="grid grid-cols-2 gap-x-4 gap-y-1 text-sm">
                    <dt class="text-muted">Mesa</dt>
                    <dd class="text-right text-fg">Mesa {{ $reserva->mesa->numero }} · {{ $reserva->mesa->zona->nombre }}, piso {{ $reserva->mesa->piso }}</dd>
                    <dt class="text-muted">Cliente</dt>
                    <dd class="text-right text-fg">{{ $reserva->user->name }}</dd>
                    <dt class="text-muted">Fecha</dt>
                    <dd class="text-right text-fg">{{ $reserva->fecha_reserva->translatedFormat('j \d\e F \d\e Y') }} · {{ $reserva->turno->nombre }}</dd>
                    <dt class="text-muted">Personas</dt>
                    <dd class="text-right text-fg">{{ $reserva->personas }}</dd>
                </dl>

                @forelse ($reserva->pedidos as $pedido)
                    <section class="space-y-2" aria-label="Ronda {{ $loop->iteration }}">
                        <div class="flex items-baseline justify-between gap-3 border-b border-line pb-1">
                            <h3 class="font-medium text-fg">Ronda {{ $loop->iteration }}</h3>
                            <p class="text-xs text-muted">
                                {{ $pedido->created_at->format('H:i') }}
                                @if ($pedido->estado->codigo !== 'entregado')
                                    · <span class="text-ocupada font-medium">{{ $pedido->estado->etiqueta }}: todavía no se entregó</span>
                                @endif
                            </p>
                        </div>

                        <table class="w-full text-sm">
                            <thead class="sr-only">
                                <tr><th>Plato</th><th>Cantidad</th><th>Precio</th><th>Importe</th></tr>
                            </thead>
                            <tbody>
                                @foreach ($pedido->items as $item)
                                    <tr class="align-top">
                                        <td class="py-0.5 pr-2 text-fg">
                                            {{ $item->plato->nombre }}
                                            @if ($item->notas)
                                                <span class="block text-xs text-muted">{{ $item->notas }}</span>
                                            @endif
                                        </td>
                                        <td class="py-0.5 px-2 text-right text-muted whitespace-nowrap">{{ $item->cantidad }} × {{ number_format((float) $item->precio_unitario, 2) }}</td>
                                        <td class="py-0.5 pl-2 text-right text-fg whitespace-nowrap tabular-nums">{{ number_format($item->cantidad * (float) $item->precio_unitario, 2) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </section>
                @empty
                    <p class="text-sm text-muted">Esta mesa no pidió nada.</p>
                @endforelse

                <div class="flex items-baseline justify-between border-t-2 border-line-strong pt-3">
                    <p class="titulo text-2xl text-fg">Total</p>
                    <p class="titulo text-2xl text-fg tabular-nums">S/ {{ number_format((float) $total, 2) }}</p>
                </div>

                @if ($pago)
                    <p class="text-sm text-fg">
                        <span class="font-medium">Pagado</span> con {{ mb_strtolower($pago->metodoPago->etiqueta) }}
                        el {{ $pago->fecha_pago->translatedFormat('j \d\e F') }} a las {{ $pago->fecha_pago->format('H:i') }}.
                    </p>
                @endif

                <p class="text-center text-xs text-muted">Los precios incluyen impuestos. Pago simulado: este ticket no es un comprobante de pago.</p>
            </article>

            <div class="print:hidden flex flex-wrap items-start gap-3">
                <button type="button" class="btn btn-secondary" onclick="window.print()">Imprimir</button>
            </div>

            @if ($reserva->estado->codigo === 'sentada')
                <form method="POST" action="{{ route('tickets.pay', $reserva) }}" class="print:hidden tarjeta p-6 space-y-4"
                      x-data="{ enviando: false }" x-on:submit="enviando = true">
                    @csrf
                    <input type="hidden" name="total_visto" value="{{ $total }}">
                    <h3 class="titulo text-2xl text-fg">Cobrar S/ {{ number_format((float) $total, 2) }}</h3>

                    @if ($sinEntregar)
                        <p class="text-sm text-ocupada font-medium">Hay una ronda que todavía no se entregó. Entrégala desde la cocina antes de cobrar.</p>
                    @endif

                    <fieldset class="space-y-2">
                        <legend class="text-sm text-muted">Método de pago</legend>
                        <div class="flex flex-wrap gap-3">
                            @foreach ($metodos as $metodo)
                                <label class="flex items-center gap-2 rounded-lg border border-line px-3 py-2 min-h-[2.75rem] text-fg">
                                    <input type="radio" name="metodo_pago_id" value="{{ $metodo->id }}" required
                                           @checked((int) old('metodo_pago_id') === $metodo->id)>
                                    {{ $metodo->etiqueta }}
                                </label>
                            @endforeach
                        </div>
                        <x-input-error :messages="$errors->get('metodo_pago_id')" class="mt-2" />
                    </fieldset>

                    <p class="text-sm text-muted">Al cobrar, la reserva queda pagada y la mesa ya no recibe más rondas.</p>
                    <x-primary-button x-bind:disabled="enviando" :disabled="$sinEntregar">Cobrar</x-primary-button>
                </form>
            @elseif (! $pago)
                <p class="print:hidden text-sm text-muted">Esta reserva está {{ mb_strtolower($reserva->estado->etiqueta) }}: solo se cobra una mesa sentada.</p>
            @endif
        </div>
    </div>
</x-app-layout>
