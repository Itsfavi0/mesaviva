<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use Database\Seeders\UsuariosDemoSeeder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    /**
     * Display the login view.
     */
    public function create(): View
    {
        return view('auth.login', ['cuentasDemo' => $this->cuentasDemo(), 'claveDemo' => UsuariosDemoSeeder::CLAVE]);
    }

    /**
     * Las cuentas de demostración que existen de verdad en la base, para listarlas en el login. Vacío en producción
     * y cuando se apaga con `mesaviva.mostrar_cuentas_demo`: nunca se anuncia una clave conocida donde no debe.
     *
     * @return list<array{email: string, rol: string, detalle: string}>
     */
    private function cuentasDemo(): array
    {
        if (app()->isProduction() || ! config('mesaviva.mostrar_cuentas_demo')) {
            return [];
        }

        $cuentas = config('mesaviva.cuentas_demo');
        $existentes = User::whereIn('email', array_column($cuentas, 'email'))->pluck('email')->all();

        return array_values(array_filter($cuentas, fn (array $cuenta) => in_array($cuenta['email'], $existentes, true)));
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        $request->session()->regenerate();

        return redirect()->intended(route('dashboard', absolute: false));
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect('/');
    }
}
