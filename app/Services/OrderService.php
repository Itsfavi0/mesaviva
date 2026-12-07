<?php

namespace App\Services;

use App\Exceptions\Order\DishNotAvailable;
use App\Exceptions\Order\InvalidOrder;
use App\Exceptions\Order\InvalidOrderTransition;
use App\Exceptions\Order\ReservationClosed;
use App\Exceptions\Order\ReservationNotSeated;
use App\Models\EstadoPedido;
use App\Models\Pedido;
use App\Models\Plato;
use App\Models\Reserva;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Reglas de negocio de los pedidos. Un pedido es una «ronda»: una reserva puede tener varias.
 * Los controladores (T16 y T17) solo llaman a estos métodos.
 */
class OrderService
{
    /** Cuántas unidades de un mismo plato admite una línea del pedido. */
    public const CANTIDAD_MINIMA = 1;

    public const CANTIDAD_MAXIMA = 20;

    /** Largo máximo de la nota de un plato (la columna `items_pedido.notas` es un VARCHAR(255)). */
    public const LARGO_MAXIMO_NOTA = 255;

    /** Cuántas líneas (platos distintos) admite una ronda. */
    public const LINEAS_MAXIMAS = 30;

    /** El orden en que avanza un pedido. No hay estado «cancelado» (decisión de Favio, 2026-12-02). */
    private const SECUENCIA = ['recibido', 'preparando', 'listo', 'entregado'];

    /**
     * Crea una ronda de pedido para una reserva.
     *
     * - Un cliente solo puede pedir en SU reserva y cuando está `sentada`.
     * - El personal y el administrador pueden pedir con la reserva `confirmada` o `sentada`.
     * - Una reserva cancelada, que no se presentó o ya completada no admite pedidos de nadie.
     * - Solo se pide para reservas **de hoy**: la cocina solo muestra los pedidos de hoy, así que una ronda de otro día
     *   se aceptaría y no la vería nadie.
     * - Todo o nada: si un plato falla, no se crea ni el pedido ni ninguna línea.
     *
     * @param  array<int, array{plato_id: int|string, cantidad: int|string, notas?: ?string}>  $items
     *
     * @throws InvalidOrder
     * @throws DishNotAvailable
     * @throws ReservationClosed
     * @throws ReservationNotSeated
     * @throws AuthorizationException
     */
    public function place(Reserva $reserva, User $actor, array $items): Pedido
    {
        // Primero lo que no necesita la base: la forma del pedido.
        $lineas = $this->validarLineas($items);

        return DB::transaction(function () use ($reserva, $actor, $lineas) {
            // La reserva se lee de nuevo y se BLOQUEA hasta terminar la transacción: así, si en ese mismo
            // instante alguien la cancela, esperamos a que termine y vemos su estado de verdad
            // (cancel() cambia el estado con un UPDATE, que espera a este bloqueo).
            $reserva = Reserva::with('estado')->lockForUpdate()->findOrFail($reserva->id);

            $this->verificarQuienPuedePedir($reserva, $actor);

            $platos = Plato::withTrashed()->whereIn('id', array_column($lineas, 'plato_id'))->get()->keyBy('id');

            foreach ($lineas as $linea) {
                $plato = $platos->get($linea['plato_id']);

                if ($plato === null) {
                    throw new DishNotAvailable;
                }

                if ($plato->trashed() || ! $plato->disponible) {
                    throw DishNotAvailable::llamado($plato->nombre);
                }
            }

            $pedido = Pedido::create([
                'reserva_id' => $reserva->id,
                'estado_id' => $this->estadoId('recibido'),
            ]);

            foreach ($lineas as $linea) {
                $pedido->items()->create([
                    'plato_id' => $linea['plato_id'],
                    'cantidad' => $linea['cantidad'],
                    // El precio de ahora, copiado: un cambio de precio no altera pedidos ya hechos.
                    'precio_unitario' => $platos->get($linea['plato_id'])->precio,
                    'notas' => $linea['notas'],
                ]);
            }

            return $pedido->load(['estado', 'items']);
        });
    }

    /**
     * Pasa el pedido al estado siguiente: recibido → preparando → listo → entregado.
     * Solo hacia adelante: de «entregado» no se avanza ni se vuelve atrás.
     *
     * El cambio es un UPDATE condicionado al estado que esta copia del pedido vio. Si dos pantallas de
     * cocina tienen el mismo pedido abierto y las dos pulsan «siguiente», la segunda no encuentra el
     * estado que esperaba, no escribe nada y no se salta un paso (misma técnica que ReservationService).
     *
     * @throws InvalidOrderTransition
     */
    public function advance(Pedido $pedido): Pedido
    {
        $ids = EstadoPedido::pluck('id', 'codigo');
        $actual = $ids->search($pedido->estado_id);

        if (! in_array($actual, self::SECUENCIA, true)) {
            throw new InvalidOrderTransition('Este pedido tiene un estado que no se reconoce.');
        }

        $siguiente = $this->siguiente($actual);

        if ($siguiente === null) {
            throw InvalidOrderTransition::yaEntregado();
        }

        $filas = Pedido::whereKey($pedido->getKey())
            ->where('estado_id', $pedido->estado_id)
            ->update(['estado_id' => $ids[$siguiente]]);

        if ($filas !== 1) {
            throw InvalidOrderTransition::yaCambio();
        }

        return $pedido->refresh()->load('estado');
    }

    /**
     * El código del estado que viene después de `$codigo`, o null si ya es el último («entregado»).
     * La pantalla de cocina lo usa para escribir en el botón a dónde va a pasar el pedido.
     */
    public function siguiente(string $codigo): ?string
    {
        $posicion = array_search($codigo, self::SECUENCIA, true);

        return $posicion === false ? null : (self::SECUENCIA[$posicion + 1] ?? null);
    }

    /**
     * @throws AuthorizationException
     * @throws ReservationClosed
     * @throws ReservationNotSeated
     */
    private function verificarQuienPuedePedir(Reserva $reserva, User $actor): void
    {
        $estado = $reserva->estado->codigo;
        $esPersonal = $actor->tieneRol('personal', 'administrador');

        // Un cliente: lo primero es que la reserva sea suya. Va antes que cualquier otra comprobación para no
        // revelar nada de una reserva ajena (por ejemplo, que está cancelada).
        if (! $esPersonal && $reserva->user_id !== $actor->id) {
            throw new AuthorizationException('Solo quien hizo la reserva puede pedir en ella.');
        }

        if (! in_array($estado, ['confirmada', 'sentada'], true)) {
            throw new ReservationClosed;
        }

        if (! $reserva->fecha_reserva->isSameDay(now())) {
            throw ReservationClosed::deOtroDia();
        }

        // El personal y el administrador piden por cualquier mesa abierta de hoy; un cliente, solo ya sentado.
        if (! $esPersonal && $estado !== 'sentada') {
            throw new ReservationNotSeated;
        }
    }

    /**
     * Revisa la forma de cada línea y la deja limpia: `plato_id` y `cantidad` enteros, `notas` texto o null.
     *
     * @param  array<int, mixed>  $items
     * @return array<int, array{plato_id: int, cantidad: int, notas: ?string}>
     *
     * @throws InvalidOrder
     */
    private function validarLineas(array $items): array
    {
        if ($items === []) {
            throw new InvalidOrder('El pedido no tiene ningún plato.');
        }

        if (count($items) > self::LINEAS_MAXIMAS) {
            throw new InvalidOrder('Una ronda admite hasta '.self::LINEAS_MAXIMAS.' platos distintos.');
        }

        $lineas = [];

        foreach ($items as $item) {
            $platoId = is_array($item) ? filter_var($item['plato_id'] ?? null, FILTER_VALIDATE_INT) : false;
            $cantidad = is_array($item) ? filter_var($item['cantidad'] ?? null, FILTER_VALIDATE_INT) : false;
            $notas = is_array($item) ? ($item['notas'] ?? null) : null;

            if ($platoId === false) {
                throw new InvalidOrder('Cada línea del pedido debe indicar un plato.');
            }

            if ($cantidad === false || $cantidad < self::CANTIDAD_MINIMA || $cantidad > self::CANTIDAD_MAXIMA) {
                throw new InvalidOrder('La cantidad de cada plato debe estar entre '.self::CANTIDAD_MINIMA.' y '.self::CANTIDAD_MAXIMA.'.');
            }

            if ($notas !== null && ! is_string($notas)) {
                throw new InvalidOrder('La nota de un plato debe ser texto.');
            }

            $notas = $notas === null ? null : trim($notas);

            if ($notas !== null && mb_strlen($notas) > self::LARGO_MAXIMO_NOTA) {
                throw new InvalidOrder('La nota de un plato admite hasta '.self::LARGO_MAXIMO_NOTA.' caracteres.');
            }

            $lineas[] = [
                'plato_id' => $platoId,
                'cantidad' => $cantidad,
                'notas' => $notas === '' ? null : $notas,
            ];
        }

        return $lineas;
    }

    private function estadoId(string $codigo): int
    {
        return EstadoPedido::where('codigo', $codigo)->firstOrFail()->id;
    }
}
