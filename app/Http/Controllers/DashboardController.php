<?php

namespace App\Http\Controllers;

use App\Models\DiaAtencion;
use App\Models\ListaEspera;
use App\Models\Mesa;
use App\Models\Plato;
use App\Models\Reserva;
use App\Models\Turno;
use App\Services\AvailabilityService;
use App\Services\ReservationService;
use App\Services\WaitlistService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * La página de inicio de quien ya inició sesión. Cada rol ve lo suyo:
 * el cliente, su próxima reserva (como un boleto, con su mesa en el plano); el personal y el
 * administrador, sus accesos de trabajo.
 * Además de su próxima reserva, le muestra las siguientes, cuántas veces nos visitó, cómo está la noche, unos platos
 * de la carta y los horarios y reglas, para que la página tenga algo útil que contarle.
 * No tiene reglas de negocio: solo busca los datos, prepara los textos y deja que la vista elija qué mostrar.
 */
class DashboardController extends Controller
{
    /** Cuántas reservas más (después de la próxima) se listan. */
    private const OTRAS_RESERVAS = 5;

    /** Cuántos días se ofrecen en «Reserva tu próxima visita». */
    private const DIAS_DE_HORARIOS = 5;

    /** Cuántos platos de la carta se sugieren. */
    private const PLATOS_SUGERIDOS = 4;

    public function __invoke(Request $request, AvailabilityService $disponibilidad, WaitlistService $lista): View
    {
        $usuario = $request->user();
        $ahora = CarbonImmutable::now();
        $pendientes = $this->reservasPendientes($usuario);
        $proxima = $pendientes->first();

        // La lista de espera: las que ya avisaron («Se liberó una mesa») y las que siguen esperando, cada una con su «cuándo».
        $esperas = $lista->pendientesDe($usuario)->map(fn (ListaEspera $espera) => [
            'espera' => $espera,
            'cuando' => $this->cuando(CarbonImmutable::parse($espera->fecha_reserva->toDateString()), $ahora),
        ]);

        return view('dashboard', [
            'primerNombre' => strtok(trim($usuario->name), ' ') ?: $usuario->name,
            'hoy' => $ahora,
            'avisos' => $esperas->filter(fn (array $fila) => $fila['espera']->estado === 'avisada')->values(),
            'esperas' => $esperas->filter(fn (array $fila) => $fila['espera']->estado === 'esperando')->values(),
            'proxima' => $proxima,
            'boleto' => $proxima ? $this->boleto($proxima, $ahora) : null,
            // Las mesas de ese piso, para el plano pequeño con la suya resaltada.
            'mesasDelPiso' => $proxima ? Mesa::where('activa', true)->where('piso', $proxima->mesa->piso)->get() : collect(),
            // Las que siguen a la próxima, cada una con su «cuándo» (Hoy, Mañana, Sábado 12 de diciembre).
            'otras' => $pendientes->slice(1, self::OTRAS_RESERVAS)->map(fn (Reserva $reserva) => [
                'reserva' => $reserva,
                'cuando' => $this->cuando(CarbonImmutable::parse($reserva->fecha_reserva->toDateString()), $ahora),
            ])->values(),
            'visitas' => $usuario->reservas()->whereHas('estado', fn ($estado) => $estado->where('codigo', 'completada'))->count(),
            'platos' => $this->platosSugeridos($ahora),
            'horarios' => $this->horarios($disponibilidad, $ahora),
            'turnos' => Turno::where('activo', true)->orderBy('hora_inicio')->get(),
            'dias' => $this->diasAbiertos(),
        ]);
    }

    /**
     * Las reservas vivas (confirmadas o sentadas) de hoy en adelante, la más cercana primero.
     *
     * @return Collection<int, Reserva>
     */
    private function reservasPendientes($usuario): Collection
    {
        $ahora = CarbonImmutable::now();

        return $usuario->reservas()
            ->pendientes()
            ->with(['mesa.zona', 'turno', 'estado'])
            ->get()
            // Sin pedidos, nada cierra la visita sola hasta el cierre de días: una mesa sentada cuyo turno ya terminó deja
            // de ser «Estás en la mesa N» (el cliente ya se fue) y no tapa el boleto de su siguiente reserva.
            ->reject(fn (Reserva $reserva) => ! config('mesaviva.pedidos')
                && $reserva->estado->codigo === 'sentada'
                && CarbonImmutable::parse($reserva->fecha_reserva->toDateString().' '.$reserva->turno->hora_fin) < $ahora)
            ->sortBy(fn (Reserva $reserva) => $reserva->fecha_reserva->toDateString().' '.$reserva->turno->hora_inicio)
            ->values();
    }

    /**
     * Unos platos de la carta, con foto. Cambian de un día al siguiente: se toma una ventana de la carta que
     * se corre un lugar por día, así la página no muestra siempre lo mismo.
     *
     * @return Collection<int, Plato>
     */
    private function platosSugeridos(CarbonImmutable $ahora): Collection
    {
        $platos = Plato::where('disponible', true)->whereNotNull('ruta_imagen')->with('categoria')->orderBy('id')->get();

        if ($platos->isEmpty()) {
            return $platos;
        }

        $desde = $ahora->dayOfYear % $platos->count();

        return $platos->slice($desde)->concat($platos->take($desde))->take(self::PLATOS_SUGERIDOS)->values();
    }

    /**
     * Los horarios que puede elegir: los próximos días abiertos, cada uno con sus turnos y cuántas mesas
     * libres quedan en cada uno. Son pocos días (cada turno es una consulta), no toda la ventana de reservas.
     *
     * @return Collection<int, array{etiqueta: string, corta: string, fecha: string, turnos: list<array{id: int, nombre: string, inicio: string, fin: string, libres: int, total: int}>}>
     */
    private function horarios(AvailabilityService $disponibilidad, CarbonImmutable $ahora): Collection
    {
        return $disponibilidad->proximosServicios($ahora, self::DIAS_DE_HORARIOS)->map(fn (array $servicio) => [
            'etiqueta' => $servicio['fecha']->isSameDay($ahora) ? 'Esta noche' : $this->cuando($servicio['fecha'], $ahora),
            'corta' => match (true) {
                $servicio['fecha']->isSameDay($ahora) => 'Hoy',
                $servicio['fecha']->isSameDay($ahora->addDay()) => 'Mañana',
                default => ucfirst($servicio['fecha']->translatedFormat('D j')),
            },
            'fecha' => $servicio['fecha']->toDateString(),
            'turnos' => $servicio['turnos']->map(function (Turno $turno) use ($disponibilidad, $servicio) {
                $resumen = $disponibilidad->resumen($servicio['fecha'], $turno);

                return [
                    'id' => $turno->id,
                    'nombre' => $turno->nombre,
                    'inicio' => substr($turno->hora_inicio, 0, 5),
                    'fin' => substr($turno->hora_fin, 0, 5),
                    'libres' => $resumen['libres'],
                    'total' => $resumen['total'],
                ];
            })->values()->all(),
        ])->values();
    }

    /** «todos los días» o «de lunes a sábado»... según los días que abre el local. */
    private function diasAbiertos(): string
    {
        $abiertos = DiaAtencion::where('abierto', true)->orderBy('dia_semana')->pluck('dia_semana');

        return match (true) {
            $abiertos->count() === 7 => 'todos los días',
            $abiertos->isEmpty() => 'sin días de atención por ahora',
            default => $abiertos->map(fn (int $dia) => DiaAtencion::NOMBRES[$dia])->implode(', '),
        };
    }

    /** «Hoy», «Mañana» o «Sábado 12 de diciembre». */
    private function cuando(CarbonImmutable $fecha, CarbonImmutable $ahora): string
    {
        return match (true) {
            $fecha->isSameDay($ahora) => 'Hoy',
            $fecha->isSameDay($ahora->addDay()) => 'Mañana',
            default => ucfirst($fecha->translatedFormat('l j \d\e F')),
        };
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

        return ['sentada' => $sentada, 'cuando' => $this->cuando($fecha, $ahora), 'cuenta' => $cuenta, 'cancelar' => $cancelar];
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
