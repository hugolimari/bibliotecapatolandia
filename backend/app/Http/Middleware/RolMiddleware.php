<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RolMiddleware
{
    /**
     * Verifica que el usuario autenticado esté activo y posea alguno de los roles permitidos.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user) {
            return response()->json([
                'message' => 'No autenticado.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        if (! $user->activo) {
            return response()->json([
                'message' => 'Tu cuenta se encuentra inactiva.',
            ], Response::HTTP_FORBIDDEN);
        }

        if ($roles !== [] && ! in_array($user->rol, $roles, true)) {
            return response()->json([
                'message' => 'No tienes autorización para realizar esta acción.',
            ], Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }
}
