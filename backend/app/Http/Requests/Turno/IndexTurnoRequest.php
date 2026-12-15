<?php

namespace App\Http\Requests\Turno;

use Illuminate\Foundation\Http\FormRequest;

class IndexTurnoRequest extends FormRequest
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
            'empleado_id' => ['nullable', 'integer', 'min:1'],
            'fecha' => ['nullable', 'date'],
        ];
    }
}
