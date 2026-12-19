<?php

namespace App\Http\Requests\Libro;

use App\Rules\IsbnUnicoNormalizado;
use App\Rules\IsbnValido;
use App\Rules\NombrePersonaValido;
use App\Rules\UrlPortadaValida;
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
            'isbn' => ['required', 'string', 'max:30', new IsbnValido(), new IsbnUnicoNormalizado(), 'unique:libros,isbn'],
            'titulo' => ['required', 'string', 'min:1', 'max:200', 'regex:/[\p{L}\p{N}]/u'],
            'autor' => ['required', 'string', 'min:2', 'max:150', new NombrePersonaValido(permitirMultiplesAutores: true)],
            'categoria' => ['required', 'string', 'max:100'],
            'descripcion' => ['nullable', 'string', 'max:2000'],
            'portada' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'portada_url' => ['nullable', 'string', 'max:500', new UrlPortadaValida()],
            'precio_venta' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999.99'],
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
