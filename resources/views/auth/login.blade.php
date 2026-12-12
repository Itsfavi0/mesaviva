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
            <section
                aria-labelledby="cuentas-demo"
                data-clave="{{ $claveDemo }}"
                x-data="{ rellenar(email, clave) {
                    document.getElementById('email').value = email;
                    document.getElementById('password').value = clave;
                    document.querySelector('main form button[type=submit]').focus();
                } }"
            >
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
        </x-slot>
    @endif
</x-guest-layout>
