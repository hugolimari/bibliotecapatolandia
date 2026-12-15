<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Libro\StoreLibroRequest;
use App\Http\Requests\Libro\UpdateLibroRequest;
use App\Models\Libro;
use App\Services\LibroService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class LibroController extends Controller
{
    public function __construct(
        private readonly LibroService $libroService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $libros = $this->libroService->listar(
            $request->only(['q', 'categoria', 'disponible_venta', 'disponible_sala'])
        );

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

    public function destroy(Libro $libro): JsonResponse
    {
        $this->libroService->eliminar($libro);

        return response()->json([
            'message' => 'Libro eliminado correctamente.',
        ]);
    }

    public function buscarPortada(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'isbn' => ['required', 'string', 'max:30'],
        ]);

        return response()->json(
            $this->libroService->buscarPortadaExterna($validated['isbn'])
        );
    }
}
