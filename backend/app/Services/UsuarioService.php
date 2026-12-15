<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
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
        $rol = $datos['rol'];
        $cargo = $rol === 'invitado' ? null : ($datos['cargo'] ?? null);

        $usuario = new User([
            'nombre' => $datos['nombre'],
            'email' => $datos['email'],
            'password' => $datos['password'],
            'cargo' => $cargo,
        ]);
        $usuario->rol = $rol;
        $usuario->activo = array_key_exists('activo', $datos) ? (bool) $datos['activo'] : true;
        $usuario->save();

        return $usuario;
    }

    /**
     * Actualiza los datos de un usuario existente y revoca tokens ante cambios críticos.
     *
     * @param  array<string, mixed>  $datos
     */
    public function actualizar(User $usuario, array $datos, ?User $actor = null): User
    {
        if ($actor !== null && $usuario->id === $actor->id) {
            if (array_key_exists('activo', $datos) && ! (bool) $datos['activo']) {
                throw new HttpResponseException(response()->json([
                    'message' => 'No puedes desactivar tu propio usuario mientras estás autenticado.',
                ], Response::HTTP_UNPROCESSABLE_ENTITY));
            }

            if (array_key_exists('rol', $datos) && $datos['rol'] !== 'gerente') {
                throw new HttpResponseException(response()->json([
                    'message' => 'No puedes cambiar tu propio rol de gerente.',
                ], Response::HTTP_UNPROCESSABLE_ENTITY));
            }
        }

        $cambioPassword = ! empty($datos['password']);
        $cambioRol = array_key_exists('rol', $datos) && $datos['rol'] !== $usuario->rol;
        $fueDesactivado = array_key_exists('activo', $datos) && ! (bool) $datos['activo'];

        $rolFinal = $datos['rol'] ?? $usuario->rol;

        $payload = collect($datos)
            ->only(['nombre', 'email', 'cargo'])
            ->toArray();

        if ($cambioPassword) {
            $payload['password'] = $datos['password'];
        }

        if ($rolFinal === 'invitado') {
            $payload['cargo'] = null;
        }

        DB::transaction(function () use ($usuario, $payload, $datos, $cambioPassword, $cambioRol, $fueDesactivado): void {
            $usuario->fill($payload);

            if (array_key_exists('rol', $datos)) {
                $usuario->rol = $datos['rol'];
            }

            if (array_key_exists('activo', $datos)) {
                $usuario->activo = (bool) $datos['activo'];
            }

            $usuario->save();

            if ($cambioPassword || $cambioRol || $fueDesactivado) {
                $usuario->tokens()->delete();
            }
        });

        return $usuario->refresh();
    }

    /**
     * Elimina un usuario evitando autoeliminación o ruptura de integridad referencial.
     */
    public function eliminar(User $usuario, User $actor): void
    {
        if ($usuario->id === $actor->id) {
            throw new HttpResponseException(response()->json([
                'message' => 'No puedes eliminar tu propio usuario mientras estás autenticado.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY));
        }

        if (
            $usuario->cajas()->exists()
            || $usuario->ventasRealizadas()->exists()
            || $usuario->compras()->exists()
            || $usuario->pasesLectura()->exists()
        ) {
            throw new HttpResponseException(response()->json([
                'message' => 'No se puede eliminar un usuario con cajas, ventas o pases registrados. Puedes desactivarlo editando su estado.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY));
        }

        DB::transaction(function () use ($usuario): void {
            $usuario->tokens()->delete();
            $usuario->delete();
        });
    }
}
