<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreWaitlistRequest extends FormRequest
{
    /** Cualquier usuario con sesión puede anotarse; el middleware `auth` ya lo exige. */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * El cliente nunca se pide en el formulario: la espera es de quien tiene la sesión. Que el turno esté lleno, el día
     * abierto y la ventana de fechas las decide WaitlistService.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'fecha' => ['required', 'date_format:Y-m-d'],
            'turno_id' => ['required', 'integer', Rule::exists('turnos', 'id')->where('activo', true)],
            'personas' => ['required', 'integer', 'min:1', 'max:8'],
        ];
    }
}
