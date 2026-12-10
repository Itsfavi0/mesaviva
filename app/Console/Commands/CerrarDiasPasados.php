<?php

namespace App\Console\Commands;

use App\Services\ReservationService;
use Illuminate\Console\Command;

/**
 * Cierra las reservas de los días que ya pasaron: las sentadas pasan a «completada» y las confirmadas que nunca
 * llegaron, a «no se presentó». Se programa cada día a las 4:00 (routes/console.php) y se puede correr a mano.
 * Las reglas están en `ReservationService::closePastDays`.
 */
class CerrarDiasPasados extends Command
{
    protected $signature = 'reservas:cerrar-dias-pasados';

    protected $description = 'Cierra las reservas de días pasados que el personal dejó abiertas (sentadas → completada, confirmadas → no se presentó)';

    public function handle(ReservationService $reservas): int
    {
        $cerradas = $reservas->closePastDays();

        $this->info(sprintf(
            'Reservas de días pasados cerradas: %d %s, %d %s.',
            $cerradas['completadas'],
            $cerradas['completadas'] === 1 ? 'visita terminada' : 'visitas terminadas',
            $cerradas['no_presentadas'],
            $cerradas['no_presentadas'] === 1 ? 'no presentada' : 'no presentadas',
        ));

        return self::SUCCESS;
    }
}
