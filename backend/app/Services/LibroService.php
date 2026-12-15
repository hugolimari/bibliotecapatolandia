<?php

namespace App\Services;

use App\Models\Libro;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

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
    public function crear(array $datos, ?UploadedFile $portada = null): Libro
    {
        $portadaUrl = $this->resolverPortadaParaGuardar($datos, $portada, (string) $datos['isbn']);

        return Libro::create([
            'isbn' => $datos['isbn'],
            'titulo' => $datos['titulo'],
            'autor' => $datos['autor'],
            'categoria' => $datos['categoria'],
            'descripcion' => $datos['descripcion'] ?? null,
            'portada_url' => $portadaUrl,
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
    public function actualizar(Libro $libro, array $datos, ?UploadedFile $portada = null): Libro
    {
        $payload = collect($datos)
            ->only(['isbn', 'titulo', 'autor', 'categoria', 'descripcion', 'stock_venta', 'stock_sala'])
            ->toArray();

        if (array_key_exists('precio_venta', $datos)) {
            $payload['precio_venta'] = bcadd((string) $datos['precio_venta'], '0', 2);
        }

        $isbnObjetivo = (string) ($datos['isbn'] ?? $libro->isbn);
        if ($portada !== null || ! empty($datos['eliminar_portada']) || array_key_exists('portada_url', $datos)) {
            $payload['portada_url'] = $this->resolverPortadaParaGuardar(
                $datos,
                $portada,
                $isbnObjetivo,
                $libro->portada_url
            );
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

        $portadaAnterior = $libro->portada_url;
        $libro->delete();
        $this->eliminarArchivoPortadaLocal($portadaAnterior);
    }

    /**
     * Consulta fuentes externas (Open Library y Google Books) para sugerir una portada por ISBN.
     *
     * @return array{encontrada: bool, portada_url: string|null, fuente: string|null}
     */
    public function buscarPortadaExterna(string $isbn): array
    {
        $isbnLimpio = preg_replace('/[^0-9Xx]/', '', $isbn) ?? '';
        if ($isbnLimpio === '') {
            return ['encontrada' => false, 'portada_url' => null, 'fuente' => null];
        }

        try {
            $urlOpenLibrary = "https://covers.openlibrary.org/b/isbn/{$isbnLimpio}-L.jpg?default=false";
            $olResp = Http::timeout(5)->get($urlOpenLibrary);
            $contentType = strtolower((string) $olResp->header('Content-Type'));
            if ($olResp->successful() && str_starts_with($contentType, 'image/') && strlen($olResp->body()) > 1024) {
                return [
                    'encontrada' => true,
                    'portada_url' => $urlOpenLibrary,
                    'fuente' => 'Open Library',
                ];
            }
        } catch (Throwable) {
            // Continuamos con el proveedor de respaldo.
        }

        try {
            $gbResp = Http::timeout(5)->get('https://www.googleapis.com/books/v1/volumes', [
                'q' => "isbn:{$isbnLimpio}",
                'maxResults' => 1,
            ]);
            if ($gbResp->successful()) {
                $links = $gbResp->json('items.0.volumeInfo.imageLinks');
                $thumb = $links['large'] ?? $links['medium'] ?? $links['thumbnail'] ?? $links['smallThumbnail'] ?? null;
                if (is_string($thumb) && $thumb !== '') {
                    $urlLimpia = preg_replace('/^http:\/\//i', 'https://', $thumb) ?? $thumb;
                    $urlLimpia = str_replace('&edge=curl', '', $urlLimpia);

                    return [
                        'encontrada' => true,
                        'portada_url' => $urlLimpia,
                        'fuente' => 'Google Books',
                    ];
                }
            }
        } catch (Throwable) {
            // Sin portada disponible en línea.
        }

        return ['encontrada' => false, 'portada_url' => null, 'fuente' => null];
    }

    /**
     * Resuelve la ruta final de portada (archivo subido, eliminación, descarga local o ruta/URL).
     *
     * @param  array<string, mixed>  $datos
     */
    private function resolverPortadaParaGuardar(
        array $datos,
        ?UploadedFile $portada,
        string $isbn,
        ?string $portadaActual = null
    ): ?string {
        if ($portada !== null) {
            $nombreArchivo = $this->generarNombreArchivoPortada($isbn, $portada->getClientOriginalExtension() ?: 'jpg');
            $ruta = Storage::disk('public')->putFileAs('portadas', $portada, $nombreArchivo);
            $this->eliminarArchivoPortadaLocal($portadaActual);

            return '/storage/'.$ruta;
        }

        if (! empty($datos['eliminar_portada'])) {
            $this->eliminarArchivoPortadaLocal($portadaActual);

            return null;
        }

        if (! array_key_exists('portada_url', $datos)) {
            return $portadaActual;
        }

        $urlNueva = is_string($datos['portada_url']) ? trim($datos['portada_url']) : null;
        if ($urlNueva === '') {
            $urlNueva = null;
        }

        if ($urlNueva === null) {
            $this->eliminarArchivoPortadaLocal($portadaActual);

            return null;
        }

        if ($urlNueva === $portadaActual) {
            return $portadaActual;
        }

        if (preg_match('/^https?:\/\//i', $urlNueva) === 1) {
            $rutaLocalDescargada = $this->descargarPortadaLocal($urlNueva, $isbn);
            if ($rutaLocalDescargada !== null) {
                $this->eliminarArchivoPortadaLocal($portadaActual);

                return $rutaLocalDescargada;
            }
        }

        $this->eliminarArchivoPortadaLocal($portadaActual);

        return $urlNueva;
    }

    private function descargarPortadaLocal(string $url, string $isbn): ?string
    {
        try {
            $response = Http::timeout(6)->get($url);
            if (! $response->successful()) {
                return null;
            }

            $body = $response->body();
            if ($body === '' || strlen($body) > 2 * 1024 * 1024) {
                return null;
            }

            $contentType = strtolower((string) $response->header('Content-Type'));
            $extension = match (true) {
                str_contains($contentType, 'png') => 'png',
                str_contains($contentType, 'webp') => 'webp',
                str_contains($contentType, 'jpeg'), str_contains($contentType, 'jpg') => 'jpg',
                default => null,
            };

            if ($extension === null) {
                return null;
            }

            $nombreArchivo = $this->generarNombreArchivoPortada($isbn, $extension);
            $rutaRelativa = 'portadas/'.$nombreArchivo;
            Storage::disk('public')->put($rutaRelativa, $body);

            return '/storage/'.$rutaRelativa;
        } catch (Throwable) {
            return null;
        }
    }

    private function generarNombreArchivoPortada(string $isbn, string $extension): string
    {
        $slugIsbn = Str::slug($isbn) ?: 'libro';
        $ext = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $extension) ?: 'jpg');

        return "{$slugIsbn}-".Str::lower(Str::random(8)).".{$ext}";
    }

    private function eliminarArchivoPortadaLocal(?string $portadaUrl): void
    {
        if (! is_string($portadaUrl) || ! str_starts_with($portadaUrl, '/storage/')) {
            return;
        }

        $rutaRelativa = substr($portadaUrl, strlen('/storage/'));
        if ($rutaRelativa !== '' && Storage::disk('public')->exists($rutaRelativa)) {
            Storage::disk('public')->delete($rutaRelativa);
        }
    }

    private function esVerdadero(mixed $valor): bool
    {
        if ($valor === null || $valor === '') {
            return false;
        }

        return filter_var($valor, FILTER_VALIDATE_BOOLEAN);
    }
}
