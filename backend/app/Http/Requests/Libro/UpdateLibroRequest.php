<?php

namespace App\Http\Requests\Libro;

use App\Models\Libro;
use App\Rules\UrlPortadaValida;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateLibroRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('eliminar_portada')) {
            $this->merge([
                'eliminar_portada' => filter_var($this->input('eliminar_portada'), FILTER_VALIDATE_BOOLEAN),
            ]);
        }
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
            'portada' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'portada_url' => ['nullable', 'string', 'max:500', new UrlPortadaValida()],
            'eliminar_portada' => ['sometimes', 'boolean'],
            'precio_venta' => ['sometimes', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999.99'],
            'stock_venta' => ['sometimes', 'integer', 'min:0', 'max:1000000'],
            'stock_sala' => ['sometimes', 'integer', 'min:0', 'max:1000000'],
        ];
    }
}
