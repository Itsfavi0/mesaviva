<?php

namespace App\Http\Controllers;

use App\Models\Mesa;
use App\Models\Reserva;
use App\Services\ReservationService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * La página de inicio de quien ya inició sesión. Cada rol ve lo suyo:
 * el cliente, su próxima reserva (como un boleto, con su mesa en el plano); el personal y el
 * administrador, sus accesos de trabajo.
 * No tiene reglas de negocio: solo busca la reserva, prepara los textos y deja que la vista elija qué mostrar.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $usuario = $request->user();
        $ahora = CarbonImmutable::now();
        $proxima = $this->proximaReserva($usuario);

        return view('dashboard', [
            'primerNombre' => strtok(trim($usuario->name), ' ') ?: $usuario->name,
            'hoy' => $ahora,
            'proxima' => $proxima,
            'boleto' => $proxima ? $this->boleto($proxima, $ahora) : null,
            // Las mesas de ese piso, para el plano pequeño con la suya resaltada.
            'mesasDelPiso' => $proxima ? Mesa::where('activa', true)->where('piso', $proxima->mesa->piso)->get() : collect(),
        ]);
    }

    /** La reserva viva (confirmada o sentada) más cercana, de hoy en adelante; `null` si no hay. */
    private function proximaReserva($usuario): ?Reserva
    {
        return $usuario->reservas()
            ->pendientes()
            ->with(['mesa.zona', 'turno', 'estado'])
            ->get()
            ->sortBy(fn (Reserva $reserva) => $reserva->fecha_reserva->toDateString().' '.$reserva->turno->hora_inicio)
            ->first();
    }

    /**
     * Los textos del boleto: cuándo es, cuánto falta y hasta cuándo se puede cancelar.
     *
     * @return array{sentada: bool, cuando: string, cuenta: ?string, cancelar: ?string}
     */
    private function boleto(Reserva $reserva, CarbonImmutable $ahora): array
    {
        $fecha = CarbonImmutable::parse($reserva->fecha_reserva->toDateString());
        $inicio = CarbonImmutable::parse($fecha->toDateString().' '.$reserva->turno->hora_inicio);
        $sentada = $reserva->estado->codigo === 'sentada';

        $cuando = match (true) {
            $fecha->isSameDay($ahora) => 'Hoy',
            $fecha->isSameDay($ahora->addDay()) => 'Mañana',
            default => ucfirst($fecha->translatedFormat('l j \d\e F')),
        };

        $cuenta = null;
        if (! $sentada) {
            if ($fecha->isSameDay($ahora)) {
                $cuenta = $inicio > $ahora ? 'en '.$this->duracion((int) floor($ahora->diffInMinutes($inicio))) : 'Tu turno ya empezó';
            } else {
                $dias = (int) $ahora->startOfDay()->diffInDays($fecha);
                $cuenta = 'en '.$dias.' '.($dias === 1 ? 'día' : 'días');
            }
        }

        // Solo una reserva confirmada se puede cancelar, y hasta cierto tiempo antes del turno.
        $limite = $inicio->subHours(ReservationService::HORAS_MINIMAS_PARA_CANCELAR);
        $cancelar = null;
        if ($reserva->estado->codigo === 'confirmada' && $limite > $ahora) {
            $cancelar = 'Puedes cancelar hasta '.($limite->isSameDay($ahora)
                ? 'las '.$limite->format('H:i')
                : 'el '.$limite->translatedFormat('j \d\e F').' a las '.$limite->format('H:i'));
        }

        return ['sentada' => $sentada, 'cuando' => $cuando, 'cuenta' => $cuenta, 'cancelar' => $cancelar];
    }

    /** 420 → «7 h»; 100 → «1 h 40 min»; 25 → «25 min». */
    private function duracion(int $minutos): string
    {
        $horas = intdiv($minutos, 60);
        $resto = $minutos % 60;

        return match (true) {
            $horas === 0 => $resto.' min',
            $resto === 0 => $horas.' h',
            default => $horas.' h '.$resto.' min',
        };
    }
}
