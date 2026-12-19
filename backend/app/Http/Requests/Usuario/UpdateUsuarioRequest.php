<?php

namespace App\Http\Requests\Usuario;

use App\Models\User;
use App\Rules\NombrePersonaValido;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUsuarioRequest extends FormRequest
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
        $usuario = $this->route('usuario');
        $usuarioId = $usuario instanceof User ? $usuario->id : $usuario;

        return [
            'nombre' => ['sometimes', 'string', 'min:2', 'max:120', new NombrePersonaValido()],
            'email' => [
                'sometimes',
                'string',
                'email',
                'max:150',
                Rule::unique('users', 'email')->ignore($usuarioId),
            ],
            'password' => ['nullable', 'string', 'min:8'],
            'rol' => ['sometimes', 'string', Rule::in(['gerente', 'cajero', 'invitado'])],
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
