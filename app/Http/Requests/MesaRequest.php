<?php

namespace App\Http\Requests;

use App\Support\Losa;
use Illuminate\Contracts\Validation\Validator;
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

    /**
     * Una mesa del piso 2 debe quedar sobre la losa y fuera de la escalera (si no, el mapa 3D la dibuja flotando).
     * Solo se mira el centro de la mesa, como con los límites del salón.
     */
    public function after(): array
    {
        return [
            function (Validator $validador) {
                if ($validador->errors()->hasAny(['piso', 'pos_x', 'pos_z'])) {
                    return;
                }

                if ((int) $this->input('piso') === 2 && ! Losa::admite((float) $this->input('pos_x'), (float) $this->input('pos_z'))) {
                    $validador->errors()->add('pos_z', 'En el piso 2 la mesa debe quedar sobre la losa del mezzanine, no sobre el hueco del salón ni sobre la escalera.');
                }
            },
        ];
    }
}
