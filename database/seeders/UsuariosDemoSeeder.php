<?php

namespace Database\Seeders;

use App\Models\EstadoReserva;
use App\Models\ItemPedido;
use App\Models\Mesa;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\Plato;
use App\Models\Reserva;
use App\Models\Rol;
use App\Models\Turno;
use App\Models\User;
use App\Services\OrderService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Cuentas de demostración para ver cada vista del sitio: un administrador, un personal y cuatro clientes en
 * situaciones distintas (con reservas próximas, sentada hoy, con reserva de hoy sin sentar y sin reservas).
 * Con los pedidos prendidos, Carla además tiene rondas en la cocina.
 *
 *     php artisan db:seed --class=UsuariosDemoSeeder
 *
 * Se puede correr cuantas veces se quiera: las cuentas se actualizan y los escenarios (reservas y pedidos
 * marcados con la nota «DEMO») se borran y se vuelven a armar con las fechas de HOY. Las reservas que no
 * llevan esa marca no se tocan.
 *
 * NO NO NO en producción: todas las cuentas comparten una clave conocida (está en este archivo y en la guía).
 * El seeder se niega a correr si el entorno es `production`.
 *
 * No está en DatabaseSeeder a propósito: las pruebas lo usan y no deben encontrar usuarios que no crearon ellas.
 */
class UsuariosDemoSeeder extends Seeder
{
    public const CLAVE = 'mesaviva-demo';

    /** La marca que llevan las reservas y pedidos de demostración (columna `notas`). */
    private const MARCA = 'DEMO';

    /** @var array<string, array{0: string, 1: string, 2: string, 3: string}> clave => [nombre, rol, qué se ve] */
    private const CUENTAS = [
        'admin' => ['Admin MesaViva', 'administrador', 'Todo: menú, local, mesas de hoy y cocina'],
        'personal' => ['Rosa Quispe', 'personal', 'Mesas de hoy, cocina y pedir por una mesa'],
        'ana' => ['Ana Torres', 'cliente', '2 reservas próximas (mañana y en 5 días; es el máximo: si intenta otra, el sistema se lo dice) y 1 visita'],
        'carla' => ['Carla Ríos', 'cliente', 'Sentada hoy, con una ronda entregada y otra en preparación'],
        'bruno' => ['Bruno Salas', 'cliente', 'Reserva de hoy sin sentar (el personal puede sentarlo)'],
        'luis' => ['Luis Pérez', 'cliente', 'Sin reservas'],
    ];

    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->warn('Las cuentas de demostración tienen una clave conocida: no se crean en producción.');

            return;
        }

        // Lo que estas cuentas necesitan que exista (los cuatro seeders se pueden repetir sin pisar nada).
        $this->callSilent([RolSeeder::class, EstadoReservaSeeder::class, EstadoPedidoSeeder::class, TurnoSeeder::class]);

        $usuarios = collect(self::CUENTAS)->map(fn (array $cuenta, string $clave) => $this->cuenta($clave, $cuenta[0], $cuenta[1]));

        // Todo o nada: si algo falla a la mitad, no quedan pedidos borrados con su reserva todavía en pie.
        DB::transaction(function () use ($usuarios) {
            $this->borrarEscenariosAnteriores();
            $this->armarEscenarios($usuarios->all());
        });

        $this->command?->info('Cuentas de demostración (clave de todas: '.self::CLAVE.')');
        $this->command?->table(
            ['Correo', 'Rol', 'Qué se ve'],
            collect(self::CUENTAS)->map(fn (array $cuenta, string $clave) => ["{$clave}@mesaviva.test", $cuenta[1], $this->queSeVe($clave, $cuenta[2])])->values()->all(),
        );
    }

    /** Lo que se ve con cada cuenta; sin pedidos (lo normal) no hay cocina ni rondas que mencionar. */
    private function queSeVe(string $clave, string $conPedidos): string
    {
        if (config('mesaviva.pedidos')) {
            return $conPedidos;
        }

        return [
            'admin' => 'Todo: menú, local, mesas de hoy y el reporte de asistencia',
            'personal' => 'Mesas de hoy: sentar, «no se presentó» y «terminó»',
            'carla' => 'Sentada hoy (el personal puede cerrar su visita con «Terminó»)',
        ][$clave] ?? $conPedidos;
    }

    /** Crea la cuenta o la deja como debe estar (nombre, clave, correo verificado y rol). */
    private function cuenta(string $clave, string $nombre, string $rol): User
    {
        $usuario = User::firstOrNew(['email' => "{$clave}@mesaviva.test"]);
        $usuario->fill(['name' => $nombre, 'password' => Hash::make(self::CLAVE)]);
        $usuario->email_verified_at ??= now();
        // El rol no es asignable en masa a propósito: se pone aquí, desde el código del servidor.
        $usuario->rol()->associate(Rol::where('codigo', $rol)->firstOrFail());
        $usuario->save();

        return $usuario;
    }

    private function borrarEscenariosAnteriores(): void
    {
        $reservas = Reserva::where('notas', self::MARCA)->pluck('id');
        $pedidos = Pedido::whereIn('reserva_id', $reservas)->pluck('id');

        // Un administrador pudo cobrar una cuenta de demostración: sin borrar su pago, la clave foránea impediría borrar la reserva.
        Pago::whereIn('reserva_id', $reservas)->delete();
        ItemPedido::whereIn('pedido_id', $pedidos)->delete();
        Pedido::whereIn('id', $pedidos)->delete();
        Reserva::whereIn('id', $reservas)->delete();
    }

    /** @param  array<string, User>  $usuarios */
    private function armarEscenarios(array $usuarios): void
    {
        // Ana: dos reservas que vienen (el máximo de `config('mesaviva.max_reservas_activas')`: sirve para mostrar el aviso
        // de que ya no puede reservar más) y una visita ya hecha (hace 9 días). Para mostrar cómo se reserva, Luis no tiene ninguna.
        $this->reservar($usuarios['ana'], 1, 1, 'confirmada', 2);
        $this->reservar($usuarios['ana'], 5, 2, 'confirmada', 4);
        $this->reservar($usuarios['ana'], -9, 0, 'completada', 2);

        // Bruno: tiene mesa hoy y todavía no llega.
        $this->reservar($usuarios['bruno'], 0, 1, 'confirmada', 3);

        // Carla: ya está sentada. Con los pedidos prendidos (config/mesaviva.php), además con dos rondas en la cocina.
        $sentada = $this->reservar($usuarios['carla'], 0, 0, 'sentada', 2);

        if ($sentada !== null && config('mesaviva.pedidos')) {
            $this->pedirComoCarla($sentada, $usuarios['carla']);
        }
    }

    /**
     * Crea una reserva en una mesa libre que admita a `$personas` ese día y turno (o ninguna si no hay).
     * `$dias` cuenta desde hoy y `$turno` es la posición del turno (0 = el primero).
     */
    private function reservar(User $cliente, int $dias, int $turno, string $estado, int $personas): ?Reserva
    {
        $turnos = Turno::where('activo', true)->orderBy('hora_inicio')->get();
        $elegido = $turnos->get($turno) ?? $turnos->first();

        if ($elegido === null) {
            return null;
        }

        $fecha = CarbonImmutable::today()->addDays($dias)->toDateString();

        // Si el cliente ya tiene una reserva de verdad (sin la marca DEMO) en ese día y turno, ese escenario se omite:
        // chocaría con el índice de «una reserva por cliente y turno».
        if (Reserva::where('user_id', $cliente->id)->where('fecha_reserva', $fecha)->where('turno_id', $elegido->id)->where('activa', 1)->exists()) {
            return null;
        }

        $tomadas = Reserva::where('fecha_reserva', $fecha)->where('turno_id', $elegido->id)->where('activa', 1)->pluck('mesa_id');

        $mesa = Mesa::where('activa', true)->whereNotIn('id', $tomadas)->orderBy('numero')->get()
            ->first(fn (Mesa $candidata) => $candidata->admite($personas));

        if ($mesa === null) {
            return null;
        }

        $reserva = new Reserva;
        $reserva->forceFill([
            'user_id' => $cliente->id,
            'mesa_id' => $mesa->id,
            'turno_id' => $elegido->id,
            'fecha_reserva' => $fecha,
            'personas' => $personas,
            'estado_id' => EstadoReserva::where('codigo', $estado)->value('id'),
            'notas' => self::MARCA,
            'hora_llegada' => in_array($estado, ['sentada', 'completada'], true) ? now()->subMinutes(30) : null,
            // Una completada sigue ocupando su turno (así la cuenta la disponibilidad), igual que en la fábrica.
            'activa' => 1,
        ])->save();

        return $reserva;
    }

    /** Dos rondas hechas «como lo haría Carla»: la primera ya entregada y la segunda en preparación. */
    private function pedirComoCarla(Reserva $reserva, User $carla): void
    {
        $platos = Plato::where('disponible', true)->orderBy('id')->take(3)->get();

        if ($platos->count() < 3) {
            return; // sin carta no hay pedidos que mostrar
        }

        $pedidos = app(OrderService::class);

        $primera = $pedidos->place($reserva, $carla, [
            ['plato_id' => $platos[0]->id, 'cantidad' => 2],
            ['plato_id' => $platos[1]->id, 'cantidad' => 1],
        ]);
        foreach (range(1, 3) as $paso) { // recibido → preparando → listo → entregado
            $primera = $pedidos->advance($primera);
        }

        $segunda = $pedidos->place($reserva, $carla, [
            ['plato_id' => $platos[2]->id, 'cantidad' => 1, 'notas' => 'sin ají'],
        ]);
        $pedidos->advance($segunda);

        // Llegaron hace 25 y 6 minutos: en la cocina se ve cuánto llevan esperando.
        Pedido::whereKey($primera->id)->update(['created_at' => now()->subMinutes(25)]);
        Pedido::whereKey($segunda->id)->update(['created_at' => now()->subMinutes(6)]);
    }
}
