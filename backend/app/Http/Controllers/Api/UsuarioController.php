<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Usuario\IndexUsuarioRequest;
use App\Http\Requests\Usuario\StoreUsuarioRequest;
use App\Http\Requests\Usuario\UpdateUsuarioRequest;
use App\Models\User;
use App\Services\UsuarioService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class UsuarioController extends Controller
{
    public function __construct(
        private readonly UsuarioService $usuarioService
    ) {}

    public function index(IndexUsuarioRequest $request): JsonResponse
    {
        $filtros = $request->validated();
        $usuarios = $this->usuarioService->listar($filtros['rol'] ?? null);

        return response()->json($usuarios);
    }

    public function store(StoreUsuarioRequest $request): JsonResponse
    {
        $usuario = $this->usuarioService->crear($request->validated());

        return response()->json($usuario, Response::HTTP_CREATED);
    }

    public function show(User $usuario): JsonResponse
    {
        return response()->json($usuario);
    }

    public function update(UpdateUsuarioRequest $request, User $usuario): JsonResponse
    {
        $actualizado = $this->usuarioService->actualizar($usuario, $request->validated(), $request->user());

        return response()->json($actualizado);
    }

    public function destroy(Request $request, User $usuario): JsonResponse
    {
        $this->usuarioService->eliminar($usuario, $request->user());

        return response()->json([
            'message' => 'Usuario eliminado correctamente.',
        ]);
    }
}
