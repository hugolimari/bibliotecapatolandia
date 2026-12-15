<?php

namespace App\Http\Requests\Caja;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreMovimientoCajaRequest extends FormRequest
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
            'tipo_movimiento' => ['required', 'string', Rule::in(['ingreso', 'egreso', 'ajuste'])],
            'monto' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:99999999.99'],
            'metodo_pago' => ['sometimes', 'nullable', 'string', Rule::in(['efectivo', 'tarjeta', 'transferencia', 'qr'])],
            'descripcion' => ['nullable', 'string', 'max:255'],
        ];
    }
}
