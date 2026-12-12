<x-guest-layout>
    <div class="mb-4 text-sm text-muted">
        {{ __('Forgot your password? No problem. Just let us know your email address and we will email you a password reset link that will allow you to choose a new one.') }}
    </div>

    {{-- Con el correo en `log` o `array` el enlace no llega a ninguna bandeja: se avisa en vez de parecer un fallo. --}}
    @if (in_array(config('mail.default'), ['log', 'array'], true))
        <div role="note" class="mb-4 rounded-lg border border-line-strong p-3 text-sm text-muted">
            En este entorno de demostración no se envían correos, así que el enlace no llegará a ninguna bandeja.
            Usa una de las cuentas de prueba o pide al restaurante que restablezca tu clave.
        </div>
    @endif

    <!-- Session Status -->
    <x-auth-session-status class="mb-4" :status="session('status')" />

    <form method="POST" action="{{ route('password.email') }}">
        @csrf

        <!-- Email Address -->
        <div>
            <x-input-label for="email" :value="__('Email')" />
            <x-text-input id="email" class="block mt-1 w-full" type="email" name="email" :value="old('email')" required autofocus />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <div class="flex items-center justify-end mt-4">
            <x-primary-button>
                {{ __('Email Password Reset Link') }}
            </x-primary-button>
        </div>
    </form>
</x-guest-layout>
