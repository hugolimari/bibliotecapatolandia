<?php

namespace App\Http\Requests\Libro;

use App\Models\Libro;
use App\Rules\IsbnUnicoNormalizado;
use App\Rules\IsbnValido;
use App\Rules\NombrePersonaValido;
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
                new IsbnValido(),
                new IsbnUnicoNormalizado($libroId !== null ? (int) $libroId : null),
                Rule::unique('libros', 'isbn')->ignore($libroId),
            ],
            'titulo' => ['sometimes', 'string', 'min:1', 'max:200', 'regex:/[\p{L}\p{N}]/u'],
            'autor' => ['sometimes', 'string', 'min:2', 'max:150', new NombrePersonaValido(permitirMultiplesAutores: true)],
            'categoria' => ['sometimes', 'string', 'max:100'],
            'descripcion' => ['nullable', 'string', 'max:2000'],
            'portada' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'portada_url' => ['nullable', 'string', 'max:500', new UrlPortadaValida()],
            'eliminar_portada' => ['sometimes', 'boolean'],
            'precio_venta' => ['sometimes', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999.99'],
            'stock_venta' => ['sometimes', 'integer', 'min:0', 'max:1000000'],
            'stock_sala' => ['sometimes', 'integer', 'min:0', 'max:1000000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'titulo.regex' => 'El título debe contener al menos una letra o un número.',
        ];
    }
}
