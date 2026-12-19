<?php

namespace App\Http\Requests\Pase;

use App\Rules\NombrePersonaValido;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('nombre_visitante') && is_string($this->input('nombre_visitante'))) {
            $limpio = trim($this->input('nombre_visitante'));
            $this->merge([
                'nombre_visitante' => $limpio === '' ? null : $limpio,
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'tipo' => ['required', 'string', Rule::in(['por_hora', 'por_dia', 'mensual'])],
            'usuario_id' => ['nullable', 'integer', 'exists:users,id', 'required_without:nombre_visitante'],
            'nombre_visitante' => ['nullable', 'string', 'min:2', 'max:120', 'required_without:usuario_id', new NombrePersonaValido()],
            'minutos_totales' => ['nullable', 'integer', Rule::in([60, 120, 180, 240]), 'required_if:tipo,por_hora'],
            'metodo_pago' => ['sometimes', 'nullable', 'string', Rule::in(['efectivo', 'tarjeta', 'transferencia', 'qr'])],
        ];
    }
}
