<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Prestamo\DevolverPrestamoSalaRequest;
use App\Http\Requests\Prestamo\StorePrestamoSalaRequest;
use App\Services\PrestamoSalaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PrestamoSalaController extends Controller
{
    public function __construct(
        private readonly PrestamoSalaService $prestamoSalaService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $filtros = $request->only(['estado', 'pase_codigo', 'solo_vencidos', 'q']);

        return response()->json($this->prestamoSalaService->listar($filtros));
    }

    public function store(StorePrestamoSalaRequest $request): JsonResponse
    {
        $prestamo = $this->prestamoSalaService->prestar(
            $request->user(),
            $request->validated()
        );

        return response()->json($prestamo, Response::HTTP_CREATED);
    }

    public function show(string $codigo): JsonResponse
    {
        return response()->json($this->prestamoSalaService->consultarPorCodigo($codigo));
    }

    public function devolver(DevolverPrestamoSalaRequest $request, string $codigo): JsonResponse
    {
        $prestamo = $this->prestamoSalaService->devolver(
            $request->user(),
            $codigo,
            $request->validated('observaciones')
        );

        return response()->json($prestamo);
    }
}
