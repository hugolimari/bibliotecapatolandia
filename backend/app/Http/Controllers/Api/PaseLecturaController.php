<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pase\StorePaseRequest;
use App\Services\PaseLecturaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PaseLecturaController extends Controller
{
    public function __construct(
        private readonly PaseLecturaService $paseLecturaService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $pases = $this->paseLecturaService->listar(
            $request->only(['estado', 'tipo'])
        );

        return response()->json($pases);
    }

    public function store(StorePaseRequest $request): JsonResponse
    {
        $pase = $this->paseLecturaService->emitir(
            $request->user(),
            $request->validated()
        );

        return response()->json($pase, Response::HTTP_CREATED);
    }

    public function show(string $codigo): JsonResponse
    {
        $pase = $this->paseLecturaService->consultarPorCodigo($codigo);

        return response()->json($pase);
    }

    public function validarIngreso(string $codigo): JsonResponse
    {
        $resultado = $this->paseLecturaService->validarIngreso($codigo);

        return response()->json($resultado);
    }

    public function pausar(string $codigo): JsonResponse
    {
        $pase = $this->paseLecturaService->pausar($codigo);

        return response()->json($pase);
    }

    public function cancelar(string $codigo): JsonResponse
    {
        $pase = $this->paseLecturaService->cancelar($codigo);

        return response()->json($pase);
    }
}
