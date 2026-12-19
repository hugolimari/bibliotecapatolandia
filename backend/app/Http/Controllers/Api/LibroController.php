<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Libro\AgregarExistenciasLibroRequest;
use App\Http\Requests\Libro\BuscarPortadaRequest;
use App\Http\Requests\Libro\IndexLibroRequest;
use App\Http\Requests\Libro\StoreLibroRequest;
use App\Http\Requests\Libro\UpdateLibroRequest;
use App\Models\Libro;
use App\Services\LibroService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class LibroController extends Controller
{
    public function __construct(
        private readonly LibroService $libroService
    ) {}

    public function index(IndexLibroRequest $request): JsonResponse
    {
        $libros = $this->libroService->listar($request->validated());

        return response()->json($libros);
    }

    public function store(StoreLibroRequest $request): JsonResponse
    {
        $libro = $this->libroService->crear(
            $request->validated(),
            $request->file('portada')
        );

        return response()->json($libro, Response::HTTP_CREATED);
    }

    public function show(Libro $libro): JsonResponse
    {
        return response()->json($libro);
    }

    public function update(UpdateLibroRequest $request, Libro $libro): JsonResponse
    {
        $actualizado = $this->libroService->actualizar(
            $libro,
            $request->validated(),
            $request->file('portada')
        );

        return response()->json($actualizado);
    }

    public function agregarExistencias(AgregarExistenciasLibroRequest $request, Libro $libro): JsonResponse
    {
        $actualizado = $this->libroService->agregarExistencias(
            $libro,
            $request->validated()
        );

        return response()->json($actualizado);
    }

    public function destroy(Libro $libro): JsonResponse
    {
        $this->libroService->eliminar($libro);

        return response()->json([
            'message' => 'Libro eliminado correctamente.',
        ]);
    }

    public function buscarPortada(BuscarPortadaRequest $request): JsonResponse
    {
        $validated = $request->validated();

        return response()->json(
            $this->libroService->buscarPortadaExterna($validated['isbn'])
        );
    }

    public function buscarFicha(BuscarPortadaRequest $request): JsonResponse
    {
        $validated = $request->validated();

        return response()->json(
            $this->libroService->buscarFichaExterna($validated['isbn'])
        );
    }
}
