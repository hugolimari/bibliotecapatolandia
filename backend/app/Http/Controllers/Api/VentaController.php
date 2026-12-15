<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Venta\IndexVentaRequest;
use App\Http\Requests\Venta\StoreVentaRequest;
use App\Services\VentaService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class VentaController extends Controller
{
    public function __construct(
        private readonly VentaService $ventaService
    ) {}

    public function index(IndexVentaRequest $request): JsonResponse
    {
        $ventas = $this->ventaService->listar(
            $request->user(),
            $request->validated()
        );

        return response()->json($ventas);
    }

    public function store(StoreVentaRequest $request): JsonResponse
    {
        $venta = $this->ventaService->registrar(
            $request->user(),
            $request->validated()
        );

        return response()->json($venta, Response::HTTP_CREATED);
    }
}
