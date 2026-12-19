<?php

namespace App\Http\Requests\Libro;

use App\Rules\IsbnValido;
use Illuminate\Foundation\Http\FormRequest;

class BuscarPortadaRequest extends FormRequest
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
            'isbn' => ['required', 'string', 'max:30', new IsbnValido()],
        ];
    }
}
