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
        ];
    }
}
