<?php

namespace App\Http\Requests;

use App\Services\OrderService;
use Illuminate\Foundation\Http\FormRequest;

/**
 * La forma de una ronda de pedido: una lista de platos con su cantidad y una nota opcional.
 * Las reglas de negocio (quién puede pedir, si el plato está disponible) las decide OrderService.
 */
class StoreOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // quién puede pedir lo decide OrderService (según la reserva y el rol)
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1', 'max:'.OrderService::LINEAS_MAXIMAS],
            'items.*.plato_id' => ['required', 'integer'],
            'items.*.cantidad' => ['required', 'integer', 'min:'.OrderService::CANTIDAD_MINIMA, 'max:'.OrderService::CANTIDAD_MAXIMA],
            'items.*.notas' => ['nullable', 'string', 'max:'.OrderService::LARGO_MAXIMO_NOTA],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'items' => 'platos',
            'items.*.plato_id' => 'plato',
            'items.*.cantidad' => 'cantidad',
            'items.*.notas' => 'nota',
        ];
    }
}
