<?php

namespace App\Http\Requests\Venta;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreVentaRequest extends FormRequest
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
            'cliente_id' => ['nullable', 'integer', 'exists:users,id'],
            'metodo_pago' => ['required', 'string', Rule::in(['efectivo', 'tarjeta', 'transferencia', 'qr'])],
            'items' => ['required', 'array', 'min:1'],
            'items.*.libro_id' => ['required', 'integer', 'distinct', 'exists:libros,id'],
            'items.*.cantidad' => ['required', 'integer', 'min:1', 'max:10000'],
        ];
    }
}
