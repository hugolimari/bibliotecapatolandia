<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\IA\ChatRequest;
use App\Http\Requests\IA\GenerarPrediccionRequest;
use App\Services\IAService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class IAController extends Controller
{
    public function __construct(
        private readonly IAService $iaService
    ) {}

    public function predicciones(Request $request): JsonResponse
    {
        $filtros = $request->validate([
            'periodo' => ['nullable', 'string', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
        ]);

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
                $datos['contexto'] ?? null
            )
        );
    }
}
