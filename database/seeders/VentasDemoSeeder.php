<?php

namespace Database\Seeders;

use App\Models\DiaAtencion;
use App\Models\EstadoPedido;
use App\Models\EstadoReserva;
use App\Models\ItemPedido;
use App\Models\Mesa;
use App\Models\MetodoPago;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\Plato;
use App\Models\Reserva;
use App\Models\Rol;
use App\Models\Turno;
use App\Models\User;
use App\Services\TicketService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Ventas de demostración para ver el reporte (T20) con datos: cuentas ya cobradas en los últimos 10 días que
 * el local abrió (sin contar hoy), con sus rondas entregadas y su pago.
 *
 *     php artisan db:seed --class=VentasDemoSeeder
 *
 * Usa las mesas, turnos y platos que ya existen: si no hay mesas activas o platos disponibles, avisa y no hace
 * nada. Las reservas son de 12 clientes de demostración (comensal01@ ... comensal12@mesaviva.test, clave
 * `mesaviva-demo`), porque un cliente solo puede tener una reserva por fecha y turno.
 *
 * Se puede correr cuantas veces se quiera: borra lo que creó la vez anterior (reservas con la nota
 * «DEMO-VENTAS», con sus pedidos y pagos) y lo vuelve a armar con las fechas de HOY. No toca nada más.
 * Los números salen siempre iguales para las mismas mesas, turnos y platos (el azar tiene semilla fija).
 *
 * NO en producción: se niega a correr si el entorno es `production`. No está en DatabaseSeeder.
 */
class VentasDemoSeeder extends Seeder
{
    /** La marca que llevan las reservas de este seeder (columna `notas`). */
    public const MARCA = 'DEMO-VENTAS';

    /** Cuántos días abiertos hacia atrás se llenan. */
    public const DIAS = 10;

    private const CLIENTES = 12;

    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->warn('Las ventas de demostración no se crean en producción.');

            return;
        }

        $this->callSilent([RolSeeder::class, EstadoReservaSeeder::class, EstadoPedidoSeeder::class, MetodoPagoSeeder::class, TurnoSeeder::class, DiaAtencionSeeder::class]);

        $mesas = Mesa::where('activa', true)->orderBy('numero')->get();
        $turnos = Turno::where('activo', true)->orderBy('hora_inicio')->get();
        $platos = Plato::where('disponible', true)->orderBy('id')->get();

        if ($mesas->isEmpty() || $turnos->isEmpty() || $platos->isEmpty()) {
            $this->command?->warn('Hacen falta mesas activas, turnos activos y platos disponibles para crear ventas de demostración.');

            return;
        }

        mt_srand(2026); // mismos datos cada vez

        DB::transaction(function () use ($mesas, $turnos, $platos) {
            $this->borrarAnteriores();

            $clientes = $this->clientes();
            $dias = $this->diasAbiertos();
            $cuentas = 0;

            foreach ($dias as $dia) {
                foreach ($turnos as $turno) {
                    $cuentas += $this->llenarTurno($dia, $turno, $mesas, $clientes, $platos);
                }
            }

            $this->command?->info("Ventas de demostración: {$cuentas} cuentas cobradas en {$dias->count()} días (del {$dias->first()?->format('d/m')} al {$dias->last()?->format('d/m')}).");
        });
    }

    /** Borra las reservas de la vez anterior con todo lo que cuelga de ellas (las llaves foráneas no borran solas). */
    private function borrarAnteriores(): void
    {
        $reservas = Reserva::where('notas', self::MARCA)->pluck('id');
        $pedidos = Pedido::whereIn('reserva_id', $reservas)->pluck('id');

        ItemPedido::whereIn('pedido_id', $pedidos)->delete();
        Pedido::whereIn('id', $pedidos)->delete();
        Pago::whereIn('reserva_id', $reservas)->delete();
        Reserva::whereIn('id', $reservas)->delete();
    }

    /** @return Collection<int, User> */
    private function clientes(): Collection
    {
        $rol = Rol::where('codigo', 'cliente')->firstOrFail();
        $clave = Hash::make(UsuariosDemoSeeder::CLAVE);

        return collect(range(1, self::CLIENTES))->map(function (int $n) use ($rol, $clave) {
            $usuario = User::firstOrNew(['email' => sprintf('comensal%02d@mesaviva.test', $n)]);
            $usuario->fill(['name' => "Comensal {$n}", 'password' => $clave]);
            $usuario->email_verified_at ??= now();
            $usuario->rol()->associate($rol);
            $usuario->save();

            return $usuario;
        });
    }

    /**
     * Los últimos DIAS días en que el local abrió, del más viejo al más nuevo, sin contar hoy.
     *
     * @return Collection<int, CarbonImmutable>
     */
    private function diasAbiertos(): Collection
    {
        $dias = collect();

        for ($atras = 1; $dias->count() < self::DIAS && $atras <= 60; $atras++) {
            $dia = CarbonImmutable::today()->subDays($atras);
            if (DiaAtencion::estaAbierto($dia)) {
                $dias->prepend($dia);
            }
        }

        return $dias;
    }

    /**
     * Sienta y cobra entre el 35 % y el 85 % de las mesas libres de ese turno (más los viernes y sábados).
     * Devuelve cuántas cuentas cobró.
     *
     * @param  Collection<int, Mesa>  $mesas
     * @param  Collection<int, User>  $clientes
     * @param  Collection<int, Plato>  $platos
     */
    private function llenarTurno(CarbonImmutable $dia, Turno $turno, Collection $mesas, Collection $clientes, Collection $platos): int
    {
        $fecha = $dia->toDateString();
        $tomadas = Reserva::where('fecha_reserva', $fecha)->where('turno_id', $turno->id)->where('activa', 1)->pluck('mesa_id');
        $ocupados = Reserva::where('fecha_reserva', $fecha)->where('turno_id', $turno->id)->where('activa', 1)->pluck('user_id');

        $libres = $mesas->whereNotIn('id', $tomadas)->values();
        $disponibles = $clientes->whereNotIn('id', $ocupados)->values();

        $finDeSemana = in_array($dia->dayOfWeek, [5, 6], true);
        $porcentaje = mt_rand($finDeSemana ? 60 : 35, $finDeSemana ? 85 : 70) / 100;
        $cuantas = min((int) round($libres->count() * $porcentaje), $disponibles->count());

        $elegidas = $this->barajar($libres)->take($cuantas);
        $cerrada = EstadoReserva::where('codigo', 'completada')->value('id');
        $metodos = MetodoPago::orderBy('id')->pluck('id');
        $tickets = app(TicketService::class);

        $inicio = CarbonImmutable::parse("{$fecha} {$turno->hora_inicio}");
        $fin = CarbonImmutable::parse("{$fecha} {$turno->hora_fin}");

        foreach ($elegidas->values() as $i => $mesa) {
            $reserva = Reserva::create([
                'user_id' => $disponibles[$i]->id,
                'mesa_id' => $mesa->id,
                'turno_id' => $turno->id,
                'fecha_reserva' => $fecha,
                'personas' => mt_rand($mesa->capacidadMinima(), $mesa->capacidad),
                'estado_id' => $cerrada,
                'notas' => self::MARCA,
                'hora_llegada' => $inicio->addMinutes(mt_rand(0, 15)),
                'activa' => 1, // una completada sigue ocupando su turno, como deja el cobro de T19
            ]);

            $this->pedirRondas($reserva, $platos, $inicio);

            Pago::create([
                'reserva_id' => $reserva->id,
                'metodo_pago_id' => $metodos[mt_rand(0, $metodos->count() - 1)],
                'monto' => $tickets->total($reserva),
                // Se cobra al final del turno, cuando ya se entregó la última ronda (a los 70 minutos como mucho).
                'fecha_pago' => $fin->subMinutes(mt_rand(0, 15)),
            ]);
        }

        return $elegidas->count();
    }

    /** Una o dos rondas entregadas: cada una con 2 a 4 platos distintos y cantidades según las personas. */
    private function pedirRondas(Reserva $reserva, Collection $platos, CarbonImmutable $inicio): void
    {
        $entregado = EstadoPedido::where('codigo', 'entregado')->value('id');
        $rondas = mt_rand(1, 2);

        for ($r = 0; $r < $rondas; $r++) {
            $momento = $inicio->addMinutes(20 + 30 * $r);
            $pedido = new Pedido(['reserva_id' => $reserva->id, 'estado_id' => $entregado]);
            $pedido->created_at = $momento;
            $pedido->updated_at = $momento->addMinutes(20);
            $pedido->save();

            foreach ($this->barajar($platos)->take(mt_rand(2, min(4, $platos->count()))) as $plato) {
                ItemPedido::create([
                    'pedido_id' => $pedido->id,
                    'plato_id' => $plato->id,
                    'cantidad' => mt_rand(1, max(1, min(3, intdiv($reserva->personas + 1, 2)))),
                    'precio_unitario' => $plato->precio, // el precio se copia al pedir, como en OrderService
                ]);
            }
        }
    }

    /** Baraja con mt_rand (la semilla fija hace que salga igual cada vez). */
    private function barajar(Collection $elementos): Collection
    {
        $lista = $elementos->values()->all();
        for ($i = count($lista) - 1; $i > 0; $i--) {
            $j = mt_rand(0, $i);
            [$lista[$i], $lista[$j]] = [$lista[$j], $lista[$i]];
        }

        return collect($lista);
    }
}
