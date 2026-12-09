<?php

namespace App\Http\Requests\Libro;

use Illuminate\Foundation\Http\FormRequest;

class StoreLibroRequest extends FormRequest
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
            'isbn' => ['required', 'string', 'max:30', 'unique:libros,isbn'],
            'titulo' => ['required', 'string', 'max:200'],
            'autor' => ['required', 'string', 'max:150'],
            'categoria' => ['required', 'string', 'max:100'],
            'descripcion' => ['nullable', 'string'],
            'precio_venta' => ['required', 'numeric', 'min:0', 'max:99999999.99'],
            'stock_venta' => ['sometimes', 'integer', 'min:0', 'max:1000000'],
            'stock_sala' => ['sometimes', 'integer', 'min:0', 'max:1000000'],
        ];
    }
}
