<?php

namespace App\Http\Controllers;

use App\Models\Alergeno;
use App\Models\Categoria;
use App\Models\Reserva;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * La carta pública: platos disponibles por categoría, con un filtro que oculta los platos
 * que contienen ciertos alérgenos. No pide iniciar sesión.
 */
class MenuController extends Controller
{
    public function index(Request $request): View
    {
        $alergenos = Alergeno::orderBy('nombre')->get();

        // `?sin[]=3&sin[]=5`: ids de alérgenos a evitar. Cualquiera puede escribir lo que quiera en la dirección,
        // así que solo se aceptan cadenas con dígitos (un arreglo dentro del arreglo daría error 500) y, de esas,
        // solo los ids que existen (así nadie manda miles de valores a la consulta).
        $sin = collect($request->array('sin'))
            ->filter(fn ($id) => is_string($id) && ctype_digit($id))
            ->map(fn ($id) => (int) $id)
            ->intersect($alergenos->pluck('id'))
            ->unique()
            ->values();

        $categorias = Categoria::query()
            ->orderBy('orden')
            ->orderBy('nombre')
            ->with(['platos' => fn ($consulta) => $consulta
                ->where('disponible', true)
                // Sin ningún alérgeno de la lista: whereDoesntHave deja fuera al plato que tenga alguno.
                ->when($sin->isNotEmpty(), fn ($q) => $q->whereDoesntHave(
                    'alergenos',
                    fn ($alergeno) => $alergeno->whereIn('alergenos.id', $sin),
                ))
                ->with('alergenos')
                ->orderBy('id')])
            ->get()
            // Una categoría sin platos que ofrecer (agotados, o todos con el alérgeno) no se muestra.
            ->filter(fn (Categoria $categoria) => $categoria->platos->isNotEmpty())
            ->values();

        return view('menu', [
            'categorias' => $categorias,
            'alergenos' => $alergenos,
            'seleccionados' => $alergenos->whereIn('id', $sin->all())->values(),
            'hayFiltro' => $sin->isNotEmpty(),
            'pedido' => $this->contextoDePedido($request),
            'avisoPedido' => $this->esperaSerSentado($request),
        ]);
    }

    /**
     * Lo que necesita el carrito de la carta, o `null` si esta persona no puede pedir (un visitante, o un cliente
     * que todavía no está sentado). Un cliente pide en SU reserva sentada; el personal y el administrador
     * eligen una de las reservas abiertas de hoy. Las reglas de verdad las vuelve a comprobar OrderService al enviar.
     *
     * @return array{modo: string, reservas: list<array{id: int, etiqueta: string, estado: string}>, urls: array{enviar: string, rondas: string}}|null
     */
    private function contextoDePedido(Request $request): ?array
    {
        $usuario = $request->user();

        if ($usuario === null) {
            return null;
        }

        $urls = [
            'enviar' => route('pedidos.store', ['reserva' => '__ID__'], false),
            'rondas' => route('pedidos.index', ['reserva' => '__ID__'], false),
        ];

        if ($usuario->tieneRol('personal', 'administrador')) {
            $reservas = Reserva::query()
                ->whereDate('fecha_reserva', CarbonImmutable::today()->toDateString())
                ->where('activa', 1)
                ->whereHas('estado', fn ($estado) => $estado->whereIn('codigo', ['confirmada', 'sentada']))
                ->with(['mesa', 'user', 'estado'])
                ->get()
                ->sortBy(fn (Reserva $reserva) => $reserva->mesa->numero)
                ->map(fn (Reserva $reserva) => [
                    'id' => $reserva->id,
                    'etiqueta' => "Mesa {$reserva->mesa->numero} · {$reserva->user->name}",
                    'estado' => $reserva->estado->etiqueta,
                ])
                ->values()
                ->all();

            return ['modo' => 'personal', 'reservas' => $reservas, 'urls' => $urls];
        }

        $sentada = $usuario->reservas()->pendientes()
            ->whereHas('estado', fn ($estado) => $estado->where('codigo', 'sentada'))
            ->with(['mesa', 'estado'])
            ->first();

        return $sentada === null ? null : [
            'modo' => 'cliente',
            'reservas' => [['id' => $sentada->id, 'etiqueta' => "Mesa {$sentada->mesa->numero}", 'estado' => $sentada->estado->etiqueta]],
            'urls' => $urls,
        ];
    }

    /** ¿Es un cliente con una reserva confirmada para hoy que todavía no lo sientan? Para avisarle cuándo podrá pedir. */
    private function esperaSerSentado(Request $request): bool
    {
        $usuario = $request->user();

        if ($usuario === null || $usuario->tieneRol('personal', 'administrador')) {
            return false;
        }

        return $usuario->reservas()
            ->pendientes()
            ->whereDate('fecha_reserva', CarbonImmutable::today()->toDateString())
            ->whereHas('estado', fn ($estado) => $estado->where('codigo', 'confirmada'))
            ->exists();
    }
}
