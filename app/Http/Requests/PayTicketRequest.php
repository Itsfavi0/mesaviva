<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Cobrar una cuenta: solo se elige el método (efectivo, tarjeta o billetera). El monto no viaja en el
 * formulario: lo calcula TicketService con los pedidos, así nadie puede cambiarlo desde el navegador.
 */
class PayTicketRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // la ruta ya exige el rol `personal` (o administrador)
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'metodo_pago_id' => ['required', 'integer', 'exists:metodos_pago,id'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['metodo_pago_id' => 'método de pago'];
    }
}
