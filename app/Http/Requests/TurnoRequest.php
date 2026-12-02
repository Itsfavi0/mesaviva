<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validación del formulario de un turno (crear y editar).
 */
class TurnoRequest extends FormRequest
{
    /** Las rutas ya exigen el rol administrador (middleware `role:administrador`). */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['activo' => $this->boolean('activo')]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'nombre' => ['required', 'string', 'max:60'],
            'hora_inicio' => ['required', 'date_format:H:i'],
            // `after` compara las dos horas del mismo día: así un turno nunca termina antes de empezar ni cruza la medianoche.
            'hora_fin' => ['required', 'date_format:H:i', 'after:hora_inicio'],
            'activo' => ['boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'hora_fin.after' => 'La hora de fin debe ser posterior a la de inicio, el mismo día (un turno no cruza la medianoche).',
        ];
    }
}
