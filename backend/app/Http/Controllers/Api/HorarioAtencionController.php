<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Horario\UpdateHorariosRequest;
use App\Services\HorarioAtencionService;
use Illuminate\Http\JsonResponse;

class HorarioAtencionController extends Controller
{
    public function __construct(
        private readonly HorarioAtencionService $horarioAtencionService
    ) {}

    public function index(): JsonResponse
    {
        return response()->json($this->horarioAtencionService->paraApi());
    }

    public function update(UpdateHorariosRequest $request): JsonResponse
    {
        $this->horarioAtencionService->actualizar($request->validated('horarios'));

        return response()->json($this->horarioAtencionService->paraApi());
    }
}
