<?php

namespace Database\Seeders;

use App\Models\DiaAtencion;
use App\Models\EstadoReserva;
use App\Models\Mesa;
use App\Models\Reserva;
use App\Models\Rol;
use App\Models\Turno;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Llena el local de reservas de demostración para que el mapa y los reportes no se vean vacíos:
 *
 *     php artisan db:seed --class=ReservasDemoSeeder
 *
 *  - HOY: algunas mesas sentadas, una visita terminada y varias por llegar (para «Mesas de hoy»).
 *  - Los próximos días abiertos: de 2 a 6 mesas por turno, distintas cada día (para ver el mapa con diferente ocupación).
 *  - Los últimos días abiertos: reservas ya cerradas (completadas, «no se presentó» y canceladas) para el reporte de asistencia.
 *
 * Los clientes son `cliente01@mesaviva.test` a `cliente30@mesaviva.test` (clave de `UsuariosDemoSeeder`). Cada uno
 * tiene como máximo 2 reservas pendientes, igual que la regla del sitio. No hay azar: dos corridas dan lo mismo.
 *
 * Se puede repetir: lo que lleva la nota «DEMO-RESERVAS» se borra y se arma de nuevo con las fechas de HOY. Nunca toca una
 * mesa que ya tiene reserva de otra persona ni el turno lleno de la lista de espera (`EsperaDemoSeeder`), por eso en
 * `DemoSeeder` va DESPUÉS de ese. Se niega a correr en producción (las cuentas comparten una clave conocida).
 */
class ReservasDemoSeeder extends Seeder
{
    /** La marca que llevan estas reservas (columna `notas`). */
    private const MARCA = 'DEMO-RESERVAS';

    private const CLIENTES = 30;

    /** Reservas pendientes que puede tener cada cliente (igual que `config('mesaviva.max_reservas_activas')`). */
    private const MAXIMO_PENDIENTES = 2;

    private const DIAS_FUTUROS = 5;

    private const DIAS_PASADOS = 7;

    /** Cuántas personas trae cada reserva, en este orden (la mesa se elige para que quepan). */
    private const GRUPOS = [2, 4, 2, 3, 4, 2, 6, 4, 2, 5, 4, 2, 8, 3, 4];

    /** Por día futuro (sin contar hoy) y turno: cuántas reservas. */
    private const FUTURAS = [[5, 4, 3], [3, 5, 2], [4, 2, 6], [3, 3, 2]];

    /** Por día pasado y turno: cuántas reservas ya cerradas. */
    private const PASADAS = [4, 5, 3, 3, 6, 4, 5, 2, 4, 5, 3, 6, 4, 3, 5, 2, 4, 3, 5, 4, 3];

    /** Hoy: [turno => [estado => cuántas]]. */
    private const HOY = [
        0 => ['sentada' => 2, 'completada' => 1, 'confirmada' => 2],
        1 => ['confirmada' => 3],
        2 => ['confirmada' => 2],
    ];

    /** @var array<string, int> reservas pendientes de cada cliente (por id) mientras se arma el escenario */
    private array $pendientes = [];

    /** @var array<string, true> «cliente|fecha|turno» ya usados (el índice único de la base lo exige) */
    private array $ocupados = [];

    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->warn('Las cuentas de demostración tienen una clave conocida: no se crean en producción.');

            return;
        }

        $this->callSilent([RolSeeder::class, EstadoReservaSeeder::class, TurnoSeeder::class, DiaAtencionSeeder::class]);

        $mesas = Mesa::where('activa', true)->orderBy('numero')->get();
        $turnos = Turno::where('activo', true)->orderBy('hora_inicio')->get();

        if ($mesas->isEmpty() || $turnos->isEmpty()) {
            $this->command?->warn('Faltan mesas activas o turnos: no hay dónde poner reservas.');

            return;
        }

        $clientes = collect(range(1, self::CLIENTES))->map(fn (int $n) => $this->cliente($n));
        $estados = EstadoReserva::pluck('id', 'codigo');

        DB::transaction(function () use ($mesas, $turnos, $clientes, $estados) {
            Reserva::where('notas', self::MARCA)->delete();
            $this->pendientes = [];
            $this->ocupados = [];

            $this->armarHoyYFuturo($mesas, $turnos, $clientes, $estados);
            $this->armarPasado($mesas, $turnos, $clientes, $estados);
        });

        $total = Reserva::where('notas', self::MARCA)->count();
        $this->command?->info("Reservas de demostración: {$total} (clientes cliente01@ a cliente".self::CLIENTES.'@mesaviva.test; clave: '.UsuariosDemoSeeder::CLAVE.').');
    }

    private function armarHoyYFuturo($mesas, $turnos, $clientes, $estados): void
    {
        $hoy = CarbonImmutable::today();
        $indice = 0;
        $futuro = 0; // cuántos días después de hoy ya se armaron

        foreach ($this->diasAbiertos($hoy, 1, self::DIAS_FUTUROS, incluirInicio: true) as $dia) {
            $esHoy = $dia->equalTo($hoy);
            $patron = $esHoy ? null : self::FUTURAS[$futuro++ % count(self::FUTURAS)];

            foreach ($turnos->values() as $t => $turno) {
                if ($this->esTurnoLleno($dia, $turno)) {
                    continue; // lo llena EsperaDemoSeeder para la lista de espera
                }

                // Hoy: lista fija de estados; los demás días, todas «confirmada» con una cantidad que cambia.
                $estadosDelTurno = $esHoy
                    ? collect(self::HOY[$t] ?? [])->flatMap(fn (int $n, string $estado) => array_fill(0, $n, $estado))->values()->all()
                    : array_fill(0, $patron[$t] ?? 2, 'confirmada');

                $this->llenarTurno($dia, $turno, $estadosDelTurno, $mesas, $clientes, $estados, $indice * 3 + $t);
            }
            $indice++;
        }
    }

    private function armarPasado($mesas, $turnos, $clientes, $estados): void
    {
        $hoy = CarbonImmutable::today();
        $k = 0;

        foreach ($this->diasAbiertos($hoy, -1, self::DIAS_PASADOS) as $i => $dia) {
            foreach ($turnos->values() as $t => $turno) {
                if ($this->esTurnoLleno($dia, $turno)) {
                    continue;
                }

                $cantidad = self::PASADAS[($i * 3 + $t) % count(self::PASADAS)];
                // 5 de cada 7 llegaron y terminaron; el resto, una no se presentó y otra canceló.
                $estadosDelTurno = collect(range(0, $cantidad - 1))
                    ->map(fn (int $j) => ['completada', 'completada', 'completada', 'completada', 'completada', 'no_presentado', 'cancelada'][($j + $k) % 7])
                    ->all();

                $this->llenarTurno($dia, $turno, $estadosDelTurno, $mesas, $clientes, $estados, $k);
                $k++;
            }
        }
    }

    /**
     * Crea una reserva por cada estado de la lista, en mesas libres que admitan al grupo.
     *
     * @param  list<string>  $estadosDelTurno
     */
    private function llenarTurno(CarbonImmutable $dia, Turno $turno, array $estadosDelTurno, $mesas, $clientes, $estados, int $rotacion): void
    {
        $fecha = $dia->toDateString();
        $tomadas = Reserva::where('fecha_reserva', $fecha)->where('turno_id', $turno->id)->where('activa', 1)->pluck('mesa_id')->all();
        // Se reparte por todo el local (ambos pisos) en vez de llenar siempre desde la mesa 1.
        $orden = $mesas->values()->sortBy(fn (Mesa $mesa, int $pos) => ($pos + $rotacion * 5) % $mesas->count())->values();

        foreach ($estadosDelTurno as $j => $estado) {
            $personas = self::GRUPOS[($rotacion + $j) % count(self::GRUPOS)];
            $mesa = $orden->first(fn (Mesa $m) => ! in_array($m->id, $tomadas, true) && $m->admite($personas));
            $cliente = $mesa ? $this->elegirCliente($clientes, $fecha, $turno, $estado, $rotacion + $j) : null;

            if ($mesa === null || $cliente === null) {
                continue;
            }

            $viva = ! in_array($estado, ['no_presentado', 'cancelada'], true);
            if ($viva) {
                $tomadas[] = $mesa->id;
            }

            $reserva = new Reserva;
            $reserva->forceFill([
                'user_id' => $cliente->id,
                'mesa_id' => $mesa->id,
                'turno_id' => $turno->id,
                'fecha_reserva' => $fecha,
                'personas' => $personas,
                'estado_id' => $estados[$estado],
                'notas' => self::MARCA,
                'hora_llegada' => in_array($estado, ['sentada', 'completada'], true) ? $this->horaDeLlegada($fecha, $turno, $j) : null,
                // Cancelada y «no se presentó» liberan la mesa (activa = NULL), como en el sitio.
                'activa' => $viva ? 1 : null,
            ])->save();
        }
    }

    /** Poco después de que empieza el turno; hoy, nunca en el futuro. */
    private function horaDeLlegada(string $fecha, Turno $turno, int $j): CarbonImmutable
    {
        $llegada = CarbonImmutable::parse("{$fecha} {$turno->hora_inicio}")->addMinutes(5 + $j * 3);

        return $llegada->isFuture() ? CarbonImmutable::now()->subMinutes(10 + $j * 3) : $llegada;
    }

    /** El cliente que sigue en la rueda y puede tomar esta reserva (sin chocar con su propio turno ni pasarse del máximo). */
    private function elegirCliente($clientes, string $fecha, Turno $turno, string $estado, int $desde): ?User
    {
        $pendiente = in_array($estado, ['sentada', 'confirmada'], true);

        for ($i = 0; $i < $clientes->count(); $i++) {
            $cliente = $clientes[($desde + $i) % $clientes->count()];
            $clave = "{$cliente->id}|{$fecha}|{$turno->id}";

            if (isset($this->ocupados[$clave]) || ($pendiente && ($this->pendientes[$cliente->id] ?? 0) >= self::MAXIMO_PENDIENTES)) {
                continue;
            }

            $this->ocupados[$clave] = true;
            if ($pendiente) {
                $this->pendientes[$cliente->id] = ($this->pendientes[$cliente->id] ?? 0) + 1;
            }

            return $cliente;
        }

        return null;
    }

    /**
     * Los primeros `$cuantos` días abiertos desde `$inicio` (hacia adelante con +1 y hacia atrás con -1).
     *
     * @return list<CarbonImmutable>
     */
    private function diasAbiertos(CarbonImmutable $inicio, int $sentido, int $cuantos, bool $incluirInicio = false): array
    {
        $dias = [];
        for ($n = $incluirInicio ? 0 : 1; count($dias) < $cuantos && $n <= 40; $n++) {
            $dia = $inicio->addDays($n * $sentido);
            if (DiaAtencion::estaAbierto($dia)) {
                $dias[] = $dia;
            }
        }

        return $dias;
    }

    /** ¿Es el turno que `EsperaDemoSeeder` llenó por completo? Ahí no se agrega nada (dejaría de estar lleno). */
    private function esTurnoLleno(CarbonImmutable $dia, Turno $turno): bool
    {
        return Reserva::where('notas', 'DEMO-ESPERA')->where('fecha_reserva', $dia->toDateString())->where('turno_id', $turno->id)->exists();
    }

    /** `cliente01@mesaviva.test`…: la cuenta o su actualización (nombre, clave, correo verificado y rol). */
    private function cliente(int $numero): User
    {
        $nombres = [
            'Marco Vega', 'Lucía Paredes', 'Diego Salazar', 'Valeria Núñez', 'Andrés Rojas', 'Camila Herrera', 'Mateo Castillo', 'Sofía Mendoza', 'Javier Flores', 'Daniela Cruz',
            'Sebastián Ramos', 'Fernanda Chávez', 'Gabriel Soto', 'Paula Aguilar', 'Rodrigo Medina', 'Mariana Ortiz', 'Nicolás Vargas', 'Isabel Guerrero', 'Tomás Delgado', 'Renata Campos',
            'Hugo Peña', 'Alejandra Silva', 'Martín Córdova', 'Natalia Bravo', 'Felipe Luna', 'Karina Ibarra', 'Ricardo Montes', 'Elena Cabrera', 'Óscar Lara', 'Pilar Quispe',
        ];

        $usuario = User::firstOrNew(['email' => sprintf('cliente%02d@mesaviva.test', $numero)]);
        $usuario->fill(['name' => $nombres[$numero - 1], 'password' => Hash::make(UsuariosDemoSeeder::CLAVE)]);
        $usuario->email_verified_at ??= now();
        // El rol no es asignable en masa a propósito: se pone aquí, desde el código del servidor.
        $usuario->rol()->associate(Rol::where('codigo', 'cliente')->firstOrFail());
        $usuario->save();

        return $usuario;
    }
}
