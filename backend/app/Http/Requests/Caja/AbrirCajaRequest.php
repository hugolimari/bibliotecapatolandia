<?php

namespace App\Http\Requests\Caja;

use Illuminate\Foundation\Http\FormRequest;

class AbrirCajaRequest extends FormRequest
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
            'monto_inicial' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999.99'],
            'observacion_apertura' => ['nullable', 'string', 'max:255'],
        ];
    }
}
