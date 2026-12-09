<?php

namespace App\Http\Requests\Libro;

use App\Models\Libro;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateLibroRequest extends FormRequest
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
        $libro = $this->route('libro');
        $libroId = $libro instanceof Libro ? $libro->id : $libro;

        return [
            'isbn' => [
                'sometimes',
                'string',
                'max:30',
                Rule::unique('libros', 'isbn')->ignore($libroId),
            ],
            'titulo' => ['sometimes', 'string', 'max:200'],
            'autor' => ['sometimes', 'string', 'max:150'],
            'categoria' => ['sometimes', 'string', 'max:100'],
            'descripcion' => ['nullable', 'string'],
            'precio_venta' => ['sometimes', 'numeric', 'min:0', 'max:99999999.99'],
            'stock_venta' => ['sometimes', 'integer', 'min:0', 'max:1000000'],
            'stock_sala' => ['sometimes', 'integer', 'min:0', 'max:1000000'],
        ];
    }
}
