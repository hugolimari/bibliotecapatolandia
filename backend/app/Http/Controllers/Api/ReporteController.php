<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\ReporteService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ReporteController extends Controller
{
    public function __construct(
        private readonly ReporteService $reporteService
    ) {}

    public function ventas(Request $request): JsonResponse
    {
        $filtros = $request->validate([
            'desde' => ['nullable', 'date'],
            'hasta' => ['nullable', 'date', Rule::when($request->filled('desde'), ['after_or_equal:desde'])],
        ]);

        return response()->json(
            $this->reporteService->ventas($filtros)
        );
    }

    public function inventario(Request $request): JsonResponse
    {
        $filtros = $request->validate([
            'umbral_bajo_stock' => ['nullable', 'integer', 'min:0', 'max:1000'],
        ]);

        $umbral = isset($filtros['umbral_bajo_stock']) ? (int) $filtros['umbral_bajo_stock'] : 5;

        return response()->json(
            $this->reporteService->inventario($umbral)
        );
    }

    public function caja(Request $request): JsonResponse
    {
        $filtros = $request->validate([
            'desde' => ['nullable', 'date'],
            'hasta' => ['nullable', 'date', Rule::when($request->filled('desde'), ['after_or_equal:desde'])],
        ]);

        return response()->json(
            $this->reporteService->caja($filtros)
        );
    }
}
