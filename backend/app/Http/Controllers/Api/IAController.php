<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\IA\ChatRequest;
use App\Http\Requests\IA\CopilotoRequest;
use App\Http\Requests\IA\GenerarPrediccionRequest;
use App\Http\Requests\IA\IndexPrediccionesRequest;
use App\Http\Requests\IA\RecomendacionesRequest;
use App\Http\Requests\IA\SugerirLibroRequest;
use App\Services\IAService;
use Illuminate\Http\JsonResponse;

class IAController extends Controller
{
    public function __construct(
        private readonly IAService $iaService
    ) {}

    public function predicciones(IndexPrediccionesRequest $request): JsonResponse
    {
        $filtros = $request->validated();

        return response()->json(
            $this->iaService->listarPredicciones($filtros['periodo'] ?? null)
        );
    }

    public function generarPredicciones(GenerarPrediccionRequest $request): JsonResponse
    {
        $datos = $request->validated();

        return response()->json(
            $this->iaService->generarPredicciones($datos['periodo_objetivo'] ?? null)
        );
    }

    public function chat(ChatRequest $request): JsonResponse
    {
        $datos = $request->validated();

        return response()->json(
            $this->iaService->chat(
                $datos['mensaje'],
                $datos['contexto'] ?? null,
                $datos['historial'] ?? null
            )
        );
    }

    public function recomendaciones(RecomendacionesRequest $request): JsonResponse
    {
        $datos = $request->validated();

        return response()->json(
            $this->iaService->recomendacionesConjuntas(
                $datos['libro_ids'],
                (int) ($datos['limit'] ?? 3)
            )
        );
    }

    public function anomalias(): JsonResponse
    {
        return response()->json($this->iaService->anomalias());
    }

    public function copiloto(CopilotoRequest $request): JsonResponse
    {
        $datos = $request->validated();

        return response()->json($this->iaService->copiloto($datos['pregunta']));
    }

    public function sugerirLibro(SugerirLibroRequest $request): JsonResponse
    {
        $datos = $request->validated();

        return response()->json(
            $this->iaService->sugerirLibro(
                $datos['titulo'],
                (string) ($datos['autor'] ?? ''),
                (string) ($datos['descripcion'] ?? '')
            )
        );
    }
}
