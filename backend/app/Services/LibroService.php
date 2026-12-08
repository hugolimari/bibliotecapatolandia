<?php

namespace App\Services;

use App\Models\Libro;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Exceptions\HttpResponseException;
use Symfony\Component\HttpFoundation\Response;

class LibroService
{
    /**
     * Lista libros aplicando filtros de catálogo compatibles con PostgreSQL y SQLite.
     *
     * @param  array{q?: string|null, categoria?: string|null, disponible_venta?: mixed, disponible_sala?: mixed}  $filtros
     * @return Collection<int, Libro>
     */
    public function listar(array $filtros = []): Collection
    {
        $query = Libro::query();

        $termino = isset($filtros['q']) ? trim((string) $filtros['q']) : '';
        if ($termino !== '') {
            $patron = '%'.mb_strtolower($termino, 'UTF-8').'%';

            $query->where(function (Builder $subQuery) use ($patron): void {
                $subQuery->whereRaw('LOWER(titulo) LIKE ?', [$patron])
                    ->orWhereRaw('LOWER(autor) LIKE ?', [$patron])
                    ->orWhereRaw('LOWER(isbn) LIKE ?', [$patron])
                    ->orWhereRaw('LOWER(COALESCE(descripcion, \'\')) LIKE ?', [$patron]);
            });
        }

        $categoria = isset($filtros['categoria']) ? trim((string) $filtros['categoria']) : '';
        if ($categoria !== '') {
            $query->whereRaw('LOWER(categoria) = ?', [mb_strtolower($categoria, 'UTF-8')]);
        }

        if ($this->esVerdadero($filtros['disponible_venta'] ?? null)) {
            $query->where('stock_venta', '>', 0);
        }

        if ($this->esVerdadero($filtros['disponible_sala'] ?? null)) {
            $query->where('stock_sala', '>', 0);
        }

        return $query->orderBy('titulo')->orderBy('id')->get();
    }

    /**
     * Crea un nuevo libro en el catálogo e inventario.
     *
     * @param  array<string, mixed>  $datos
     */
    public function crear(array $datos): Libro
    {
        return Libro::create([
            'isbn' => $datos['isbn'],
            'titulo' => $datos['titulo'],
            'autor' => $datos['autor'],
            'categoria' => $datos['categoria'],
            'descripcion' => $datos['descripcion'] ?? null,
            'precio_venta' => bcadd((string) $datos['precio_venta'], '0', 2),
            'stock_venta' => (int) ($datos['stock_venta'] ?? 0),
            'stock_sala' => (int) ($datos['stock_sala'] ?? 0),
        ]);
    }

    /**
     * Actualiza los datos o existencias de un libro existente.
     *
     * @param  array<string, mixed>  $datos
     */
    public function actualizar(Libro $libro, array $datos): Libro
    {
        $payload = collect($datos)
            ->only(['isbn', 'titulo', 'autor', 'categoria', 'descripcion', 'stock_venta', 'stock_sala'])
            ->toArray();

        if (array_key_exists('precio_venta', $datos)) {
            $payload['precio_venta'] = bcadd((string) $datos['precio_venta'], '0', 2);
        }

        $libro->update($payload);

        return $libro->refresh();
    }

    /**
     * Elimina un libro si no posee ventas o predicciones asociadas.
     */
    public function eliminar(Libro $libro): void
    {
        if ($libro->detalleVentas()->exists()) {
            throw new HttpResponseException(response()->json([
                'message' => 'No se puede eliminar un libro con ventas registradas.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY));
        }

        if ($libro->prediccionesDemanda()->exists()) {
            throw new HttpResponseException(response()->json([
                'message' => 'No se puede eliminar un libro con predicciones de demanda registradas.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY));
        }

        $libro->delete();
    }

    private function esVerdadero(mixed $valor): bool
    {
        if ($valor === null || $valor === '') {
            return false;
        }

        return filter_var($valor, FILTER_VALIDATE_BOOLEAN);
    }
}
