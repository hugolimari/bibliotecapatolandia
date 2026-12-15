<?php

namespace App\Http\Requests\Pase;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexPaseRequest extends FormRequest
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
            'estado' => ['nullable', 'string', Rule::in(['emitido', 'activo', 'pausado', 'cancelado', 'expirado'])],
            'tipo' => ['nullable', 'string', Rule::in(['por_hora', 'por_dia', 'mensual'])],
            'limit' => ['nullable', 'integer', 'min:1', 'max:200'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
