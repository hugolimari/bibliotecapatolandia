<?php

namespace App\Http\Requests\Usuario;

use App\Models\User;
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
            'nombre' => ['sometimes', 'string', 'max:120'],
            'email' => [
                'sometimes',
                'string',
                'email',
                'max:150',
                Rule::unique('users', 'email')->ignore($usuarioId),
            ],
            'password' => ['nullable', 'string', 'min:8'],
            'rol' => ['sometimes', 'string', Rule::in(['gerente', 'cajero', 'invitado'])],
            'cargo' => ['nullable', 'string', 'max:80'],
            'activo' => ['sometimes', 'boolean'],
        ];
    }
}
