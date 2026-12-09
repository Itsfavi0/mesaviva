<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Cobrar una cuenta: se elige el método (efectivo, tarjeta o billetera) y viaja el total que se veía. El monto
 * que se cobra no sale del formulario: lo calcula TicketService con los pedidos; el total visto solo confirma
 * que la cuenta no cambió.
 */
class PayTicketRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // la ruta ya exige el rol `administrador`
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'metodo_pago_id' => ['required', 'integer', 'exists:metodos_pago,id'],
            // El total que se veía en pantalla («117.00»): sirve para no cobrar otra cifra si la cuenta cambió.
            'total_visto' => ['required', 'string', 'regex:/^\d{1,8}\.\d{2}$/'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['metodo_pago_id' => 'método de pago', 'total_visto' => 'total'];
    }
}
