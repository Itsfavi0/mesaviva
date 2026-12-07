<?php

namespace App\Http\Controllers;

use App\Exceptions\Order\DishNotAvailable;
use App\Exceptions\Order\InvalidOrder;
use App\Exceptions\Order\ReservationClosed;
use App\Exceptions\Order\ReservationNotSeated;
use App\Http\Requests\StoreOrderRequest;
use App\Models\Pedido;
use App\Models\Reserva;
use App\Services\OrderService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Pedir desde la carta: cada envío es una «ronda» de pedido de una reserva que llega a la cocina.
 * Solo valida y traduce las respuestas: las reglas (quién puede pedir, si el plato está disponible)
 * viven en OrderService.
 */
class OrderController extends Controller
{
    public function __construct(private OrderService $pedidos) {}

    /** Las rondas de una reserva, de la primera a la última, con su estado. La ve quien la hizo y el personal. */
    public function index(Request $request, Reserva $reserva): JsonResponse
    {
        $this->autorizarVer($request, $reserva);

        $rondas = Pedido::with(['estado', 'items.plato'])
            ->where('reserva_id', $reserva->id)
            ->orderBy('id')
            ->get()
            ->values()
            ->map(fn (Pedido $pedido, int $posicion) => $this->describir($pedido, $posicion + 1));

        return response()->json($rondas);
    }

    public function store(StoreOrderRequest $request, Reserva $reserva): JsonResponse
    {
        try {
            $pedido = $this->pedidos->place($reserva, $request->user(), $request->validated('items'));
        } catch (ReservationNotSeated|AuthorizationException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        } catch (ReservationClosed|DishNotAvailable|InvalidOrder $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $pedido->load('items.plato');
        $ronda = Pedido::where('reserva_id', $reserva->id)->where('id', '<=', $pedido->id)->count();

        return response()->json($this->describir($pedido, $ronda), 201);
    }

    private function autorizarVer(Request $request, Reserva $reserva): void
    {
        $usuario = $request->user();

        if (! $usuario->tieneRol('personal', 'administrador') && $reserva->user_id !== $usuario->id) {
            abort(403, 'Solo quien hizo la reserva puede ver sus pedidos.');
        }
    }

    /**
     * Una ronda lista para el JSON: su número, su estado, la hora, sus platos y el total.
     *
     * @return array<string, mixed>
     */
    private function describir(Pedido $pedido, int $ronda): array
    {
        $items = $pedido->items->map(fn ($item) => [
            'plato' => $item->plato->nombre,
            'cantidad' => $item->cantidad,
            'notas' => $item->notas,
            'precio_unitario' => (float) $item->precio_unitario,
        ]);

        return [
            'id' => $pedido->id,
            'ronda' => $ronda,
            'estado' => ['codigo' => $pedido->estado->codigo, 'etiqueta' => $pedido->estado->etiqueta],
            'hora' => $pedido->created_at->format('H:i'),
            'items' => $items->values(),
            'total' => round($items->sum(fn (array $item) => $item['cantidad'] * $item['precio_unitario']), 2),
        ];
    }
}
