<?php

namespace App\Http\Requests\IA;

use Illuminate\Foundation\Http\FormRequest;

class CopilotoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('pregunta'))) {
            $this->merge([
                'pregunta' => trim($this->input('pregunta')),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'pregunta' => ['required', 'string', 'min:2', 'max:400'],
        ];
    }
}