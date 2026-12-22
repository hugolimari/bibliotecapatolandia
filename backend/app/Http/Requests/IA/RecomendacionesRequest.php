<?php

namespace App\Http\Requests\IA;

use Illuminate\Foundation\Http\FormRequest;

class RecomendacionesRequest extends FormRequest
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
            'libro_ids' => ['required', 'array', 'min:1', 'max:15'],
            'libro_ids.*' => ['integer', 'min:1'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:8'],
        ];
    }
}