<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreReservationRequest extends FormRequest
{
    /** Cualquier usuario con sesión puede reservar; el middleware `auth` ya lo exige. */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * El usuario nunca se pide en el formulario: la reserva se hace a nombre de quien tiene la sesión.
     * La capacidad de la mesa, el día abierto y la ventana de fechas las decide ReservationService.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'mesa_id' => ['required', 'integer', Rule::exists('mesas', 'id')->where('activa', true)],
            'turno_id' => ['required', 'integer', Rule::exists('turnos', 'id')->where('activo', true)],
            'fecha' => ['required', 'date_format:Y-m-d'],
            'personas' => ['required', 'integer', 'min:1', 'max:8'],
        ];
    }
}
