<?php

namespace App\Http\Requests\Usuario;

use App\Rules\NombrePersonaValido;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreUsuarioRequest extends FormRequest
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
            'nombre' => ['required', 'string', 'min:2', 'max:120', new NombrePersonaValido()],
            'email' => ['required', 'string', 'email', 'max:150', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
            'rol' => ['required', 'string', Rule::in(['gerente', 'cajero', 'invitado'])],
            'cargo' => ['nullable', 'string', 'min:2', 'max:80', 'regex:/^(?=.*\p{L}.*\p{L})[\p{L}\p{M}\p{N}\s.,\-\/()]+$/u'],
            'activo' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'cargo.regex' => 'El cargo debe contener al menos 2 letras y solo caracteres de texto válidos.',
        ];
    }
}
