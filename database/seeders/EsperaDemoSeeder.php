<?php

namespace Database\Seeders;

use App\Models\DiaAtencion;
use App\Models\EstadoReserva;
use App\Models\ListaEspera;
use App\Models\Mesa;
use App\Models\Reserva;
use App\Models\Rol;
use App\Models\Turno;
use App\Models\User;
use App\Services\ReservationService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Deja un turno LLENO para demostrar la lista de espera:
 *
 *     php artisan db:seed --class=EsperaDemoSeeder
 *
 * Toma el primer día abierto desde mañana y el primer turno activo, y reserva TODAS las mesas activas con clientes
 * `lleno01@mesaviva.test`, `lleno02@…` (uno por mesa, cada uno con la capacidad completa de su mesa). `lleno01` tiene una
 * mesa de 4 (si hay una libre). Con eso, Luis (`luis@mesaviva.test`, de `UsuariosDemoSeeder`) puede anotarse en la lista
 * de espera con 4 personas y recibir el aviso cuando `lleno01` cancela su reserva.
 *
 * Se puede repetir: lo que lleva la nota «DEMO-ESPERA» se borra y se arma de nuevo con las fechas de HOY. Una mesa que ya
 * tiene una reserva de otra persona en ese día y turno no se toca. Las cuentas comparten la clave de `UsuariosDemoSeeder`,
 * así que el seeder se niega a correr en producción.
 */
class EsperaDemoSeeder extends Seeder
{
    /** La marca que llevan las reservas de este seeder (columna `notas`). */
    private const MARCA = 'DEMO-ESPERA';

    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->warn('Las cuentas de demostración tienen una clave conocida: no se crean en producción.');

            return;
        }

        $this->callSilent([RolSeeder::class, EstadoReservaSeeder::class, TurnoSeeder::class, DiaAtencionSeeder::class]);

        $mesas = Mesa::where('activa', true)->orderBy('numero')->get();
        $turno = Turno::where('activo', true)->orderBy('hora_inicio')->first();
        $fecha = $this->primerDiaAbierto();

        if ($mesas->isEmpty() || $turno === null || $fecha === null) {
            $this->command?->warn('Faltan mesas activas, turnos o días abiertos: no hay turno que llenar.');

            return;
        }

        DB::transaction(function () use ($mesas, $turno, $fecha) {
            Reserva::where('notas', self::MARCA)->delete();
            ListaEspera::where('fecha_reserva', $fecha->toDateString())->where('turno_id', $turno->id)->delete();

            // Las mesas que otra persona ya tiene ese día y turno no se tocan.
            $tomadas = Reserva::where('fecha_reserva', $fecha->toDateString())
                ->where('turno_id', $turno->id)
                ->where('activa', 1)
                ->pluck('mesa_id');
            $libres = $mesas->reject(fn (Mesa $mesa) => $tomadas->contains($mesa->id))->values();

            // `lleno01` se queda con una mesa de 4 (la de la demostración); las demás, por orden de número.
            $deCuatro = $libres->first(fn (Mesa $mesa) => $mesa->capacidad === 4);
            $ordenadas = $deCuatro ? $libres->reject(fn (Mesa $mesa) => $mesa->id === $deCuatro->id)->prepend($deCuatro)->values() : $libres;

            foreach ($ordenadas as $i => $mesa) {
                Reserva::create([
                    'user_id' => $this->cliente($i + 1)->id,
                    'mesa_id' => $mesa->id,
                    'turno_id' => $turno->id,
                    'fecha_reserva' => $fecha->toDateString(),
                    'personas' => $mesa->capacidad,
                    'estado_id' => EstadoReserva::where('codigo', 'confirmada')->firstOrFail()->id,
                    'activa' => 1,
                    'notas' => self::MARCA,
                ]);
            }
        });

        $this->command?->info(sprintf(
            'Turno lleno para la lista de espera: %s, %s (%s a %s). Clave de todas las cuentas: %s',
            $fecha->translatedFormat('l j \d\e F'),
            $turno->nombre,
            substr($turno->hora_inicio, 0, 5),
            substr($turno->hora_fin, 0, 5),
            UsuariosDemoSeeder::CLAVE,
        ));
        $this->command?->line('1) Entra como luis@mesaviva.test, reserva con esa fecha y ese turno y 4 personas: «Avisarme si se libera».');
        $this->command?->line('2) Entra como lleno01@mesaviva.test, en «Mis reservas» cancela su reserva.');
        $this->command?->line('3) Vuelve a entrar como luis@mesaviva.test: el inicio dice «Se liberó una mesa».');
    }

    /** El primer día abierto desde mañana, dentro de la ventana de reservas; `null` si no hay ninguno. */
    private function primerDiaAbierto(): ?CarbonImmutable
    {
        for ($dias = 1; $dias <= ReservationService::DIAS_MAXIMOS_ADELANTE; $dias++) {
            $dia = CarbonImmutable::today()->addDays($dias);

            if (DiaAtencion::estaAbierto($dia)) {
                return $dia;
            }
        }

        return null;
    }

    /** `lleno01@mesaviva.test`, `lleno02@…`: la cuenta o su actualización (nombre, clave, correo verificado y rol). */
    private function cliente(int $numero): User
    {
        $usuario = User::firstOrNew(['email' => sprintf('lleno%02d@mesaviva.test', $numero)]);
        $usuario->fill(['name' => sprintf('Cliente lleno %02d', $numero), 'password' => Hash::make(UsuariosDemoSeeder::CLAVE)]);
        $usuario->email_verified_at ??= now();
        // El rol no es asignable en masa a propósito: se pone aquí, desde el código del servidor.
        $usuario->rol()->associate(Rol::where('codigo', 'cliente')->firstOrFail());
        $usuario->save();

        return $usuario;
    }
}
