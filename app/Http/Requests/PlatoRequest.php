<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validación del formulario de un plato (crear y editar).
 */
class PlatoRequest extends FormRequest
{
    /** Las rutas ya exigen el rol administrador (middleware `role:administrador`). */
    public function authorize(): bool
    {
        return true;
    }

    /** Una casilla sin marcar no se envía: aquí se convierte en `false` en vez de faltar. */
    protected function prepareForValidation(): void
    {
        $this->merge(['disponible' => $this->boolean('disponible')]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'categoria_id' => ['required', 'integer', 'exists:categorias,id'],
            'nombre' => ['required', 'string', 'max:100'],
            'descripcion' => ['nullable', 'string', 'max:1000'],
            'precio' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:99999.99'],
            'disponible' => ['boolean'],
            'imagen' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'alergenos' => ['nullable', 'array'],
            'alergenos.*' => ['integer', 'exists:alergenos,id'],
        ];
    }
}
