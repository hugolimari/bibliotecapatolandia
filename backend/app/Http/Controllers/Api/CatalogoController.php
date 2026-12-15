<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Libro\IndexLibroRequest;
use App\Models\Libro;
use App\Services\LibroService;
use Illuminate\Http\JsonResponse;

class CatalogoController extends Controller
{
    public function __construct(
        private readonly LibroService $libroService
    ) {}

    public function index(IndexLibroRequest $request): JsonResponse
    {
        $libros = $this->libroService->listar($request->validated());

        return response()->json($libros);
    }

    public function show(Libro $libro): JsonResponse
    {
        return response()->json($libro);
    }
}
