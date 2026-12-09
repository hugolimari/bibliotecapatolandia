<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Venta\StoreVentaRequest;
use App\Services\VentaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class VentaController extends Controller
{
    public function __construct(
        private readonly VentaService $ventaService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $filtros = $request->validate([
            'desde' => ['nullable', 'date'],
            'hasta' => ['nullable', 'date', Rule::when($request->filled('desde'), ['after_or_equal:desde'])],
            'cajero_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $ventas = $this->ventaService->listar(
            $request->user(),
            $filtros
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
