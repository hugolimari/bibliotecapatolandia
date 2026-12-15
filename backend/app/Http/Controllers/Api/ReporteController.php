<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reporte\ReporteFechasRequest;
use App\Http\Requests\Reporte\ReporteInventarioRequest;
use App\Services\ReporteService;
use Illuminate\Http\JsonResponse;

class ReporteController extends Controller
{
    public function __construct(
        private readonly ReporteService $reporteService
    ) {}

    public function ventas(ReporteFechasRequest $request): JsonResponse
    {
        return response()->json(
            $this->reporteService->ventas($request->validated())
        );
    }

    public function inventario(ReporteInventarioRequest $request): JsonResponse
    {
        $filtros = $request->validated();
        $umbral = isset($filtros['umbral_bajo_stock']) ? (int) $filtros['umbral_bajo_stock'] : 5;

        return response()->json(
            $this->reporteService->inventario($umbral)
        );
    }

    public function caja(ReporteFechasRequest $request): JsonResponse
    {
        return response()->json(
            $this->reporteService->caja($request->validated())
        );
    }
}
