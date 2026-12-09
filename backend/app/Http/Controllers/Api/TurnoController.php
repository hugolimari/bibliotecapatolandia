<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Turno\StoreTurnoRequest;
use App\Http\Requests\Turno\UpdateTurnoRequest;
use App\Models\Turno;
use App\Services\TurnoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class TurnoController extends Controller
{
    public function __construct(
        private readonly TurnoService $turnoService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $filtros = $request->validate([
            'empleado_id' => ['nullable', 'integer', 'min:1'],
            'fecha' => ['nullable', 'date'],
        ]);

        $turnos = $this->turnoService->listar($filtros);

        return response()->json($turnos);
    }

    public function misTurnos(Request $request): JsonResponse
    {
        $turnos = $this->turnoService->misTurnos($request->user());

        return response()->json($turnos);
    }

    public function store(StoreTurnoRequest $request): JsonResponse
    {
        $turno = $this->turnoService->crear($request->validated());

        return response()->json($turno, Response::HTTP_CREATED);
    }

    public function show(Turno $turno): JsonResponse
    {
        return response()->json($turno->load('empleado:id,nombre,email,rol,cargo'));
    }

    public function update(UpdateTurnoRequest $request, Turno $turno): JsonResponse
    {
        $actualizado = $this->turnoService->actualizar($turno, $request->validated());

        return response()->json($actualizado);
    }

    public function destroy(Turno $turno): JsonResponse
    {
        $this->turnoService->eliminar($turno);

        return response()->json([
            'message' => 'Turno eliminado correctamente.',
        ]);
    }
}
