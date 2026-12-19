<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Caja\AbrirCajaRequest;
use App\Http\Requests\Caja\CerrarCajaRequest;
use App\Http\Requests\Caja\StoreMovimientoCajaRequest;
use App\Models\Caja;
use App\Services\CajaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CajaController extends Controller
{
    public function __construct(
        private readonly CajaService $cajaService
    ) {}

    public function actual(Request $request): JsonResponse
    {
        $caja = $this->cajaService->obtenerCajaActual($request->user());

        if ($caja === null) {
            return JsonResponse::fromJsonString('null');
        }

        return response()->json($caja);
    }

    public function abrir(AbrirCajaRequest $request): JsonResponse
    {
        $observacion = $request->validated('observacion_apertura');

        $caja = $this->cajaService->abrir(
            $request->user(),
            (string) $request->validated('monto_inicial'),
            is_string($observacion) ? $observacion : null
        );

        return response()->json($caja, Response::HTTP_CREATED);
    }

    public function cerrar(CerrarCajaRequest $request, Caja $caja): JsonResponse
    {
        $resumen = $this->cajaService->cerrar(
            $caja,
            $request->user(),
            (string) $request->validated('monto_final_declarado')
        );

        return response()->json($resumen);
    }

    public function movimientos(Request $request, Caja $caja): JsonResponse
    {
        $movimientos = $this->cajaService->listarMovimientos($caja, $request->user());

        return response()->json($movimientos);
    }

    public function registrarMovimiento(StoreMovimientoCajaRequest $request, Caja $caja): JsonResponse
    {
        $movimiento = $this->cajaService->registrarMovimientoManual(
            $caja,
            $request->user(),
            $request->validated()
        );

        return response()->json($movimiento, Response::HTTP_CREATED);
    }
}
