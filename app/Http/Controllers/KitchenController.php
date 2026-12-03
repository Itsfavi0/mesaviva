<?php

namespace App\Http\Controllers;

use App\Exceptions\Order\InvalidOrderTransition;
use App\Models\EstadoPedido;
use App\Models\ItemPedido;
use App\Models\Pedido;
use App\Services\OrderService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Pantalla de cocina: los pedidos abiertos de hoy por orden de llegada, y el botón «siguiente estado».
 * Las reglas del cambio de estado están en OrderService; aquí solo se pide, se traduce y se responde.
 */
class KitchenController extends Controller
{
    /** Desde cuántos minutos esperando una tarjeta se marca como atrasada. */
    private const ESPERA_LARGA_MINUTOS = 15;

    public function __construct(private OrderService $pedidos) {}

    public function index(): View
    {
        return view('cocina', [
            'configuracion' => [
                // La primera carga ya trae los pedidos: la pantalla no arranca vacía.
                'pedidos' => $this->pedidosAbiertos(),
                // Rutas relativas: sirven igual en localhost que detrás de cualquier dominio.
                'urls' => [
                    'pedidos' => route('cocina.pedidos', [], false),
                    'estado' => route('pedidos.estado', ['pedido' => '__ID__'], false),
                ],
            ],
        ]);
    }

    public function pedidos(): JsonResponse
    {
        return response()->json($this->pedidosAbiertos());
    }

    /**
     * Pasa el pedido al estado siguiente.
     *
     * La pantalla manda `desde`: el estado que ella veía. Si dos pantallas ven «recibido» y las dos
     * pulsan «siguiente», la segunda no debe empujar el pedido otro paso más. Por eso el pedido se carga
     * «como lo vio la pantalla» y el UPDATE condicionado de OrderService::advance comprueba, de forma
     * atómica, que nadie lo movió mientras tanto.
     */
    public function avanzar(Request $request, Pedido $pedido): JsonResponse
    {
        $datos = $request->validate([
            'desde' => ['required', 'string', Rule::in(EstadoPedido::pluck('codigo')->all())],
        ]);

        $pedido->estado_id = EstadoPedido::where('codigo', $datos['desde'])->value('id');

        try {
            $pedido = $this->pedidos->advance($pedido);
        } catch (InvalidOrderTransition $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'id' => $pedido->id,
            'estado' => ['codigo' => $pedido->estado->codigo, 'etiqueta' => $pedido->estado->etiqueta],
        ]);
    }

    /**
     * Los pedidos sin entregar de reservas de hoy que siguen en pie (ni canceladas ni «no se presentó»),
     * del que llegó primero al que llegó último.
     *
     * @return array<int, array<string, mixed>>
     */
    private function pedidosAbiertos(): array
    {
        $hoy = CarbonImmutable::today()->toDateString();
        $etiquetas = EstadoPedido::pluck('etiqueta', 'codigo');

        return Pedido::query()
            ->with(['estado', 'items.plato', 'reserva.mesa.zona'])
            ->whereHas('estado', fn ($q) => $q->where('codigo', '!=', 'entregado'))
            ->whereHas('reserva', fn ($q) => $q
                ->whereDate('fecha_reserva', $hoy)
                ->whereHas('estado', fn ($e) => $e->whereNotIn('codigo', ['cancelada', 'no_presentado'])))
            ->orderBy('created_at')
            ->orderBy('id')
            ->get()
            ->map(fn (Pedido $pedido) => $this->describir($pedido, $etiquetas))
            ->all();
    }

    /**
     * @param  Collection<string, string>  $etiquetas  código de estado → texto para mostrar
     * @return array<string, mixed>
     */
    private function describir(Pedido $pedido, Collection $etiquetas): array
    {
        $mesa = $pedido->reserva->mesa;
        $minutos = max(0, (int) $pedido->created_at->diffInMinutes(now()));
        $siguiente = $this->pedidos->siguiente($pedido->estado->codigo);

        return [
            'id' => $pedido->id,
            'mesa' => ['numero' => $mesa->numero, 'piso' => $mesa->piso, 'zona' => $mesa->zona->nombre],
            'hora' => $pedido->created_at->format('H:i'),
            'minutos' => $minutos,
            'espera_larga' => $minutos >= self::ESPERA_LARGA_MINUTOS,
            'estado' => ['codigo' => $pedido->estado->codigo, 'etiqueta' => $pedido->estado->etiqueta],
            'siguiente' => ['codigo' => $siguiente, 'etiqueta' => $etiquetas[$siguiente] ?? $siguiente],
            'notas' => $pedido->notas,
            'items' => $pedido->items->map(fn (ItemPedido $item) => [
                'nombre' => $item->plato->nombre,
                'cantidad' => $item->cantidad,
                'notas' => $item->notas,
            ])->all(),
        ];
    }
}
