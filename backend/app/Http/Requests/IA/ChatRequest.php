<?php

namespace App\Http\Requests\IA;

use Illuminate\Foundation\Http\FormRequest;

class ChatRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('mensaje'))) {
            $this->merge([
                'mensaje' => trim($this->input('mensaje')),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'mensaje' => ['required', 'string', 'min:1', 'max:1000'],
            'contexto' => ['nullable', 'array'],
            'contexto.ultimos_libro_ids' => ['nullable', 'array', 'max:12'],
            'contexto.ultimos_libro_ids.*' => ['integer', 'min:1'],
            'contexto.ultima_categoria' => ['nullable', 'string', 'max:120'],
            'contexto.ultima_intencion' => ['nullable', 'string', 'max:60'],
            'contexto.ultima_modalidad' => ['nullable', 'string', 'in:sala,venta'],
            'historial' => ['nullable', 'array', 'max:8'],
            'historial.*.emisor' => ['required_with:historial', 'string', 'in:usuario,bot'],
            'historial.*.texto' => ['required_with:historial', 'string', 'min:1', 'max:600'],
        ];
    }
}
