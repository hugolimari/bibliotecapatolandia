<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Exceptions\HttpResponseException;
use Symfony\Component\HttpFoundation\Response;

class UsuarioService
{
    /**
     * Lista usuarios ordenados por nombre, con filtro opcional por rol.
     *
     * @return Collection<int, User>
     */
    public function listar(?string $rol = null): Collection
    {
        return User::query()
            ->when($rol, fn ($query) => $query->where('rol', $rol))
            ->orderBy('id')
            ->get();
    }

    /**
     * Crea un usuario desde el panel de gerencia.
     *
     * @param  array<string, mixed>  $datos
     */
    public function crear(array $datos): User
    {
        return User::create([
            'nombre' => $datos['nombre'],
            'email' => $datos['email'],
            'password' => $datos['password'],
            'rol' => $datos['rol'],
            'cargo' => $datos['cargo'] ?? null,
            'activo' => $datos['activo'] ?? true,
        ]);
    }

    /**
     * Actualiza los datos de un usuario existente.
     *
     * @param  array<string, mixed>  $datos
     */
    public function actualizar(User $usuario, array $datos): User
    {
        $payload = collect($datos)
            ->only(['nombre', 'email', 'rol', 'cargo', 'activo'])
            ->toArray();

        if (! empty($datos['password'])) {
            $payload['password'] = $datos['password'];
        }

        $usuario->update($payload);

        return $usuario->refresh();
    }

    /**
     * Elimina un usuario evitando que el gerente autenticado se autoelimine.
     */
    public function eliminar(User $usuario, User $actor): void
    {
        if ($usuario->id === $actor->id) {
            throw new HttpResponseException(response()->json([
                'message' => 'No puedes eliminar tu propio usuario mientras estás autenticado.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY));
        }

        $usuario->tokens()->delete();
        $usuario->delete();
    }
}
