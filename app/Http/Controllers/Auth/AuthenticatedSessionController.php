<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\Reserva;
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
        $cuentasDemo = $this->cuentasDemo();

        return view('auth.login', [
            'cuentasDemo' => $cuentasDemo,
            'claveDemo' => UsuariosDemoSeeder::CLAVE,
            // Solo se busca donde se muestran los pasos (nunca en producción).
            'turnoLleno' => $cuentasDemo === [] ? null : $this->turnoLleno(),
        ]);
    }

    /**
     * El turno lleno que deja `EsperaDemoSeeder` (sus reservas llevan la nota «DEMO-ESPERA»), para que el paso de la lista
     * de espera de «Pasos a seguir» diga qué día y turno abrir. Nulo si no hay ninguno o si ya pasó.
     *
     * @return array{cuando: string, hora: string, url: string}|null
     */
    private function turnoLleno(): ?array
    {
        $reserva = Reserva::with('turno')
            ->where('notas', 'DEMO-ESPERA')
            ->where('activa', 1)
            ->where('fecha_reserva', '>=', now()->toDateString())
            ->orderBy('fecha_reserva')
            ->first();

        if ($reserva === null) {
            return null;
        }

        return [
            'cuando' => $reserva->fecha_reserva->translatedFormat('l j \d\e F'),
            'hora' => substr($reserva->turno->hora_inicio, 0, 5),
            'url' => route('reservar', ['fecha' => $reserva->fecha_reserva->toDateString(), 'turno' => $reserva->turno_id, 'personas' => 4]),
        ];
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
