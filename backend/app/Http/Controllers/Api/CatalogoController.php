<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Libro;
use App\Services\LibroService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CatalogoController extends Controller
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

    public function show(Libro $libro): JsonResponse
    {
        return response()->json($libro);
    }
}
