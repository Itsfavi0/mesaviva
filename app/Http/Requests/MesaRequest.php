<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validación del formulario de una mesa (crear y editar).
 */
class MesaRequest extends FormRequest
{
    /** Las rutas ya exigen el rol administrador (middleware `role:administrador`). */
    public function authorize(): bool
    {
        return true;
    }

    /** Una casilla sin marcar no se envía: aquí se convierte en `false` en vez de faltar. */
    protected function prepareForValidation(): void
    {
        $this->merge(['activa' => $this->boolean('activa')]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'zona_id' => ['required', 'integer', 'exists:zonas,id'],
            // Al editar, la mesa puede conservar su propio número (`ignore`).
            'numero' => ['required', 'integer', 'min:1', 'max:65535', Rule::unique('mesas', 'numero')->ignore($this->route('mesa'))],
            'piso' => ['required', 'integer', 'in:1,2'],
            'capacidad' => ['required', 'integer', 'between:1,8'],
            // Metros desde la esquina superior izquierda del salón (x a la derecha, z hacia abajo).
            // El límite es el tamaño del salón de config/salon.php: una mesa no puede quedar fuera del plano.
            'pos_x' => ['required', 'numeric', 'decimal:0,2', 'between:0,'.config('salon.ancho')],
            'pos_z' => ['required', 'numeric', 'decimal:0,2', 'between:0,'.config('salon.fondo')],
            'forma' => ['required', Rule::in(['redonda', 'cuadrada', 'rectangular'])],
            'activa' => ['boolean'],
        ];
    }
}
