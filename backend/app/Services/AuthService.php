<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpFoundation\Response;

class AuthService
{
    /**
     * Registra un nuevo usuario público forzando el rol 'invitado'.
     *
     * @param  array<string, mixed>  $datos
     * @return array{token: string, user: User}
     */
    public function register(array $datos): array
    {
        $user = new User([
            'nombre' => $datos['nombre'],
            'email' => $datos['email'],
            'password' => $datos['password'],
            'cargo' => null,
        ]);
        $user->rol = 'invitado';
        $user->activo = true;
        $user->save();

        $token = $user->createToken('auth_token')->plainTextToken;

        return [
            'token' => $token,
            'user' => $user,
        ];
    }

    /**
     * Autentica un usuario activo y emite un token Bearer de Sanctum.
     *
     * @param  array{email: string, password: string}  $credenciales
     * @return array{token: string, user: User}
     *
     * @throws AuthenticationException
     */
    public function login(array $credenciales): array
    {
        $user = User::where('email', $credenciales['email'])->first();

        if (! $user || ! Hash::check($credenciales['password'], $user->password)) {
            throw new AuthenticationException('Credenciales inválidas.');
        }

        if (! $user->activo) {
            throw new HttpResponseException(response()->json([
                'message' => 'Tu cuenta se encuentra inactiva.',
            ], Response::HTTP_FORBIDDEN));
        }

        $token = $user->createToken('auth_token')->plainTextToken;

        return [
            'token' => $token,
            'user' => $user,
        ];
    }

    /**
     * Revoca el token de acceso actual del usuario autenticado.
     */
    public function logout(User $user): void
    {
        $user->currentAccessToken()?->delete();
    }
}
