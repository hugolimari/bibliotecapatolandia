<?php

namespace App\Http\Requests\Pase;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'tipo' => ['required', 'string', Rule::in(['por_hora', 'por_dia', 'mensual'])],
            'usuario_id' => ['nullable', 'integer', 'exists:users,id'],
            'nombre_visitante' => ['nullable', 'string', 'max:120'],
            'minutos_totales' => ['nullable', 'integer', 'min:1', 'max:1440', 'required_if:tipo,por_hora'],
            'metodo_pago' => ['sometimes', 'nullable', 'string', Rule::in(['efectivo', 'tarjeta', 'transferencia', 'qr'])],
        ];
    }
}
