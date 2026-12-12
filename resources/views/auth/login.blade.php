<x-guest-layout>
    <!-- Session Status -->
    <x-auth-session-status class="mb-4" :status="session('status')" />

    <form method="POST" action="{{ route('login') }}">
        @csrf

        <!-- Email Address -->
        <div>
            <x-input-label for="email" :value="__('Email')" />
            <x-text-input id="email" class="block mt-1 w-full" type="email" name="email" :value="old('email')" required autofocus autocomplete="username" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <!-- Password -->
        <div class="mt-4">
            <x-input-label for="password" :value="__('Password')" />

            <x-text-input id="password" class="block mt-1 w-full"
                            type="password"
                            name="password"
                            required autocomplete="current-password" />

            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <!-- Remember Me -->
        <div class="block mt-4">
            <label for="remember_me" class="inline-flex items-center">
                <input id="remember_me" type="checkbox" class="rounded border-line-strong text-link shadow-sm focus:ring-focus" name="remember">
                <span class="ms-2 text-sm text-muted">{{ __('Remember me') }}</span>
            </label>
        </div>

        <div class="flex items-center justify-end mt-4">
            @if (Route::has('password.request'))
                <a class="underline text-sm text-muted hover:text-fg rounded-md focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-focus" href="{{ route('password.request') }}">
                    {{ __('Forgot your password?') }}
                </a>
            @endif

            <x-primary-button class="ms-3">
                {{ __('Log in') }}
            </x-primary-button>
        </div>
    </form>

    {{-- Para quien evalúa el sistema. El controlador solo manda las cuentas que EXISTEN y nada en producción. Va en el panel lateral del layout (a la derecha desde `lg`, debajo en pantallas pequeñas). --}}
    @if (! empty($cuentasDemo))
        <x-slot name="lateral">
            @php
                $existen = array_column($cuentasDemo, 'email');
                // Cada paso: el texto y, si lleva cuenta, el correo para rellenar el formulario con un toque.
                $pasos = [
                    ['texto' => 'Entra como Luis, un cliente sin reservas. Abre «Reservar», marca fecha, turno y personas, y toca una mesa libre (plano 3D o «Lista»). Después mírala en «Mis reservas».', 'cuenta' => 'luis@mesaviva.test'],
                    ['texto' => 'Lista de espera: abre un turno lleno con 4 personas. No queda ninguna mesa: toca «Avisarme si se libera».', 'cuenta' => null],
                    ['texto' => 'Sal (menú con tu nombre) y entra como lleno01@mesaviva.test. En «Mis reservas», cancela su reserva.', 'cuenta' => 'lleno01@mesaviva.test'],
                    ['texto' => 'Vuelve a entrar como Luis: el inicio dice «Se liberó una mesa». Toca «Reservar ahora».', 'cuenta' => 'luis@mesaviva.test'],
                    ['texto' => 'Personal: entra y abre «Mesas de hoy» para sentar a un cliente o marcarlo como «Terminó».', 'cuenta' => 'personal@mesaviva.test'],
                    ['texto' => 'Administrador: entra y mira el menú, el local, las mesas de hoy y el reporte.', 'cuenta' => 'admin@mesaviva.test'],
                    ['texto' => 'Recuperar la contraseña: crea una cuenta con tu correo («Registrarse», arriba a la derecha) y luego pide «¿Olvidaste tu contraseña?». El enlace llega por correo.', 'cuenta' => null],
                ];
            @endphp
            <div
                data-clave="{{ $claveDemo }}"
                x-data="{ rellenar(email, clave) {
                    document.getElementById('email').value = email;
                    document.getElementById('password').value = clave;
                    document.querySelector('main form button[type=submit]').focus();
                } }"
            >
                <section aria-labelledby="pasos-demo">
                    <h2 id="pasos-demo" class="titulo text-xl text-fg">Pasos a seguir</h2>
                    <p class="mt-1 text-xs text-muted">Un recorrido corto para probar el sistema, en este orden.</p>

                    <ol class="mt-3 space-y-3">
                        @foreach ($pasos as $i => $paso)
                            <li class="flex gap-3">
                                <span aria-hidden="true" class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full border border-line-strong text-xs text-fg">{{ $i + 1 }}</span>
                                <div class="min-w-0 text-sm text-muted">
                                    <p><span class="font-medium text-fg">Paso {{ $i + 1 }}.</span> {{ $paso['texto'] }}</p>

                                    @if ($i === 1)
                                        @if ($turnoLleno)
                                            <p class="mt-1">
                                                El turno lleno es el <span class="text-fg">{{ $turnoLleno['cuando'] }}, {{ $turnoLleno['hora'] }}</span>.
                                                <a href="{{ $turnoLleno['url'] }}" class="underline text-link rounded-md focus:outline-none focus:ring-2 focus:ring-focus">Abrir ese turno</a>
                                                (inicia sesión antes).
                                            </p>
                                        @else
                                            <p class="mt-1">Busca un turno que diga «0 mesas libres».</p>
                                        @endif
                                    @endif

                                    @if ($paso['cuenta'] && ($paso['cuenta'] === 'lleno01@mesaviva.test' || in_array($paso['cuenta'], $existen, true)))
                                        <button
                                            type="button"
                                            class="mt-1 text-xs underline text-link rounded-md focus:outline-none focus:ring-2 focus:ring-focus"
                                            @click="rellenar(@js($paso['cuenta']), $root.dataset.clave)"
                                        >
                                            Rellenar con {{ $paso['cuenta'] }}
                                        </button>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ol>
                </section>

                <section aria-labelledby="cuentas-demo" class="mt-6 border-t border-line pt-5">
                    <h2 id="cuentas-demo" class="titulo text-xl text-fg">Cuentas de prueba</h2>
                    <p class="mt-1 text-xs text-muted">
                        Toca una para rellenar el formulario. Clave de todas: <code class="rounded bg-surface2 px-1.5 py-0.5 text-fg">{{ $claveDemo }}</code>
                    </p>

                    <ul class="mt-3 space-y-2">
                        @foreach ($cuentasDemo as $cuenta)
                            <li>
                                <button
                                    type="button"
                                    class="w-full rounded-lg border border-line-strong px-3 py-2 text-left transition-colors hover:bg-surface2 focus:outline-none focus:ring-2 focus:ring-focus"
                                    @click="rellenar(@js($cuenta['email']), $root.dataset.clave)"
                                >
                                    <span class="block text-sm text-fg">
                                        <span class="font-medium">{{ $cuenta['rol'] }}</span>
                                        <span class="text-muted">· {{ $cuenta['email'] }}</span>
                                    </span>
                                    <span class="block text-xs text-muted">{{ $cuenta['detalle'] }}</span>
                                </button>
                            </li>
                        @endforeach
                    </ul>
                </section>
            </div>
        </x-slot>
    @endif
</x-guest-layout>
