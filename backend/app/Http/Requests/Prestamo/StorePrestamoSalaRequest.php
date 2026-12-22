<?php

namespace App\Http\Requests\Prestamo;

use Illuminate\Foundation\Http\FormRequest;

class StorePrestamoSalaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('pase_codigo'))) {
            $this->merge([
                'pase_codigo' => strtoupper(trim($this->input('pase_codigo'))),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'pase_codigo' => ['required', 'string', 'max:40'],
            'libro_id' => ['required', 'integer', 'exists:libros,id'],
            'observaciones' => ['nullable', 'string', 'max:255'],
        ];
    }
}
