<?php

namespace App\Http\Controllers;

use App\Models\Categoria;
use App\Models\Plato;
use App\Models\Turno;
use App\Services\AvailabilityService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * La página de inicio pública. No tiene reglas de negocio: junta lo que la vista muestra,
 * que sale de los datos reales (las reservas de la noche, la carta y el estado de las mesas).
 */
class HomeController extends Controller
{
    public function __invoke(AvailabilityService $disponibilidad): View
    {
        $ahora = CarbonImmutable::now();
        $servicio = $disponibilidad->proximoServicio($ahora);
        $noche = null;
        $mesasPorPiso = collect();

        if ($servicio !== null) {
            $fecha = $servicio['fecha'];
            $turnos = $servicio['turnos']->map(fn (Turno $turno) => [
                'id' => $turno->id,
                'nombre' => $turno->nombre,
                'inicio' => substr($turno->hora_inicio, 0, 5),
                'fin' => substr($turno->hora_fin, 0, 5),
                'resumen' => $disponibilidad->resumen($fecha, $turno),
            ]);
            $primero = $servicio['turnos']->first();
            // Sin tamaño de grupo: el plano del inicio muestra lo que hay reservado, no a quién le cabe.
            $mesasPorPiso = $disponibilidad->forSlot($fecha, $primero, null)->groupBy('piso');

            $noche = [
                'fecha' => $fecha,
                'cuando' => match (true) {
                    $fecha->isSameDay($ahora) => 'Esta noche',
                    $fecha->isSameDay($ahora->addDay()) => 'Mañana',
                    default => 'El '.$fecha->translatedFormat('l j \d\e F'),
                },
                'turnos' => $turnos,
                'primero' => $turnos->first(),
                'mesa_libre' => $mesasPorPiso->flatten(1)->firstWhere('estado', 'libre'),
            ];
        }

        $categorias = Categoria::query()
            ->orderBy('orden')
            ->orderBy('nombre')
            ->with(['platos' => fn ($consulta) => $consulta->where('disponible', true)->orderBy('id')])
            ->get()
            ->filter(fn (Categoria $categoria) => $categoria->platos->isNotEmpty())
            ->values();

        return view('welcome', [
            'noche' => $noche,
            'mesasPorPiso' => $mesasPorPiso,
            'categorias' => $categorias,
            'totalPlatos' => $categorias->sum(fn (Categoria $categoria) => $categoria->platos->count()),
            'portada' => $this->fotosDePortada($categorias),
        ]);
    }

    /**
     * Las fotos de la portada: el primer plato con foto de tres categorías distintas (las que haya).
     * Si la carta tiene menos de tres categorías con foto, la portada se arma con las que existan.
     *
     * @param  Collection<int, Categoria>  $categorias
     * @return Collection<int, Plato>
     */
    private function fotosDePortada(Collection $categorias): Collection
    {
        $primeras = $categorias
            ->map(fn (Categoria $categoria) => $categoria->platos->first(fn (Plato $plato) => filled($plato->ruta_imagen)))
            ->filter()
            ->values();

        if ($primeras->count() <= 3) {
            return $primeras;
        }

        // Primera (el marco grande), una de en medio y la última: tres platos de tipos distintos.
        return collect([$primeras->first(), $primeras[intdiv($primeras->count(), 2)], $primeras->last()]);
    }
}
