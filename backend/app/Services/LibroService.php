<?php

namespace App\Services;

use App\Models\Libro;
use App\Rules\UrlPortadaValida;
use finfo;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class LibroService
{
    private const MAX_BYTES_PORTADA = 2 * 1024 * 1024;

    private const EXTENSIONES_PERMITIDAS = ['jpg', 'jpeg', 'png', 'webp'];

    /**
     * Lista libros aplicando filtros de catálogo compatibles con PostgreSQL y SQLite.
     *
     * @param  array{q?: string|null, categoria?: string|null, disponible_venta?: mixed, disponible_sala?: mixed, limit?: int|string|null, per_page?: int|string|null}  $filtros
     * @return Collection<int, Libro>|LengthAwarePaginator
     */
    public function listar(array $filtros = []): Collection|LengthAwarePaginator
    {
        $query = Libro::query();

        $termino = isset($filtros['q']) ? trim((string) $filtros['q']) : '';
        if ($termino !== '') {
            $patron = '%'.mb_strtolower($termino, 'UTF-8').'%';
            $isbnCompacto = strtolower($this->normalizarIsbnCompacto($termino));
            $buscarComoIsbn = strlen($isbnCompacto) >= 6
                && preg_match('/^[0-9x\-\s]+$/i', $termino) === 1;
            $isbnEquivalente = null;
            if ($buscarComoIsbn) {
                $upper = strtoupper($isbnCompacto);
                if (strlen($upper) === 10) {
                    $isbnEquivalente = $this->isbn10AIsbn13($upper);
                } elseif (strlen($upper) === 13) {
                    $isbnEquivalente = $this->isbn13AIsbn10($upper);
                }
            }

            $query->where(function (Builder $subQuery) use ($patron, $buscarComoIsbn, $isbnCompacto, $isbnEquivalente): void {
                $subQuery->whereRaw('LOWER(titulo) LIKE ?', [$patron])
                    ->orWhereRaw('LOWER(autor) LIKE ?', [$patron])
                    ->orWhereRaw('LOWER(isbn) LIKE ?', [$patron])
                    ->orWhereRaw('LOWER(COALESCE(descripcion, \'\')) LIKE ?', [$patron]);

                if ($buscarComoIsbn) {
                    $subQuery->orWhereRaw(
                        "REPLACE(REPLACE(LOWER(isbn), '-', ''), ' ', '') LIKE ?",
                        ['%'.$isbnCompacto.'%']
                    );

                    if ($isbnEquivalente !== null) {
                        $subQuery->orWhereRaw(
                            "REPLACE(REPLACE(LOWER(isbn), '-', ''), ' ', '') = ?",
                            [strtolower($isbnEquivalente)]
                        );
                    }
                }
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

        $query->orderBy('titulo')->orderBy('id');

        if (! empty($filtros['per_page'])) {
            return $query->paginate((int) $filtros['per_page']);
        }

        if (! empty($filtros['limit'])) {
            $query->limit((int) $filtros['limit']);
        }

        return $query->get();
    }

    /**
     * Crea un nuevo libro en el catálogo e inventario.
     *
     * @param  array<string, mixed>  $datos
     */
    public function crear(array $datos, ?UploadedFile $portada = null): Libro
    {
        $resultadoPortada = $this->prepararPortadaParaGuardar($datos, $portada, (string) $datos['isbn']);

        try {
            return Libro::create([
                'isbn' => $datos['isbn'],
                'titulo' => $datos['titulo'],
                'autor' => $datos['autor'],
                'categoria' => $datos['categoria'],
                'descripcion' => $datos['descripcion'] ?? null,
                'portada_url' => $resultadoPortada['portada_url'],
                'precio_venta' => bcadd((string) $datos['precio_venta'], '0', 2),
                'stock_venta' => (int) ($datos['stock_venta'] ?? 0),
                'stock_sala' => (int) ($datos['stock_sala'] ?? 0),
            ]);
        } catch (Throwable $e) {
            if ($resultadoPortada['archivo_nuevo'] !== null) {
                $this->eliminarArchivoPortadaLocal($resultadoPortada['archivo_nuevo']);
            }
            throw $e;
        }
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

        $portadaAnterior = $libro->portada_url;
        $archivoNuevo = null;
        $debeEliminarAnterior = false;

        $isbnObjetivo = (string) ($datos['isbn'] ?? $libro->isbn);
        if ($portada !== null || ! empty($datos['eliminar_portada']) || array_key_exists('portada_url', $datos)) {
            $resultadoPortada = $this->prepararPortadaParaGuardar(
                $datos,
                $portada,
                $isbnObjetivo,
                $portadaAnterior
            );
            $payload['portada_url'] = $resultadoPortada['portada_url'];
            $archivoNuevo = $resultadoPortada['archivo_nuevo'];
            $debeEliminarAnterior = $resultadoPortada['reemplaza_anterior']
                && $portadaAnterior !== null
                && $portadaAnterior !== $resultadoPortada['portada_url'];
        }

        try {
            $libro->update($payload);
        } catch (Throwable $e) {
            if ($archivoNuevo !== null) {
                $this->eliminarArchivoPortadaLocal($archivoNuevo);
            }
            throw $e;
        }

        if ($debeEliminarAnterior) {
            $this->eliminarArchivoPortadaLocal($portadaAnterior, $libro->id);
        }

        return $libro->refresh();
    }

    /**
     * Incrementa de forma atómica las existencias de venta y/o sala de un libro.
     *
     * @param  array{cantidad_venta?: int|string, cantidad_sala?: int|string}  $datos
     */
    public function agregarExistencias(Libro $libro, array $datos): Libro
    {
        return DB::transaction(function () use ($libro, $datos): Libro {
            /** @var Libro $bloqueado */
            $bloqueado = Libro::query()
                ->whereKey($libro->id)
                ->lockForUpdate()
                ->firstOrFail();

            $venta = (int) ($datos['cantidad_venta'] ?? 0);
            $sala = (int) ($datos['cantidad_sala'] ?? 0);

            if ($bloqueado->stock_venta + $venta > 1000000 || $bloqueado->stock_sala + $sala > 1000000) {
                throw new HttpResponseException(response()->json([
                    'message' => 'La existencia resultante no puede superar 1,000,000 de unidades.',
                ], Response::HTTP_UNPROCESSABLE_ENTITY));
            }

            if ($venta > 0) {
                $bloqueado->stock_venta += $venta;
            }
            if ($sala > 0) {
                $bloqueado->stock_sala += $sala;
            }

            $bloqueado->save();

            return $bloqueado->refresh();
        });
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

        $libroId = $libro->id;
        $portadaAnterior = $libro->portada_url;
        $libro->delete();
        $this->eliminarArchivoPortadaLocal($portadaAnterior, $libroId);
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
     * Consulta Google Books y Open Library para autocompletar la ficha bibliográfica por ISBN.
     *
     * @return array{encontrada: bool, fuente: string|null, titulo: string|null, autor: string|null, descripcion: string|null, portada_url: string|null}
     */
    public function buscarFichaExterna(string $isbn): array
    {
        $isbnLimpio = $this->normalizarIsbnCompacto($isbn);
        $vacia = [
            'encontrada' => false,
            'fuente' => null,
            'titulo' => null,
            'autor' => null,
            'descripcion' => null,
            'portada_url' => null,
        ];

        if ($isbnLimpio === '') {
            return $vacia;
        }

        $titulo = null;
        $autor = null;
        $descripcion = null;
        $portadaUrl = null;
        $fuentes = [];

        // 1. Google Books
        try {
            $gbResp = Http::timeout(5)->get('https://www.googleapis.com/books/v1/volumes', [
                'q' => "isbn:{$isbnLimpio}",
                'maxResults' => 1,
            ]);

            if ($gbResp->successful()) {
                $info = $gbResp->json('items.0.volumeInfo');
                if (is_array($info)) {
                    $aporto = false;

                    $rawTitulo = isset($info['title']) && is_string($info['title']) ? trim($info['title']) : '';
                    $rawSubtitulo = isset($info['subtitle']) && is_string($info['subtitle']) ? trim($info['subtitle']) : '';
                    if ($rawTitulo !== '') {
                        $titulo = $rawSubtitulo !== '' ? "{$rawTitulo}: {$rawSubtitulo}" : $rawTitulo;
                        $aporto = true;
                    }

                    if (! empty($info['authors']) && is_array($info['authors'])) {
                        $autores = array_values(array_filter(
                            array_map(fn ($a) => is_string($a) ? trim($a) : '', $info['authors']),
                            fn (string $a) => $a !== ''
                        ));
                        if (! empty($autores)) {
                            $autor = implode(', ', $autores);
                            $aporto = true;
                        }
                    }

                    if (isset($info['description']) && is_string($info['description'])) {
                        $descLimpia = $this->limpiarTextoExterno($info['description']);
                        if ($descLimpia !== '') {
                            $descripcion = $descLimpia;
                            $aporto = true;
                        }
                    }

                    $links = $info['imageLinks'] ?? null;
                    if (is_array($links)) {
                        $thumb = $links['large'] ?? $links['medium'] ?? $links['thumbnail'] ?? $links['smallThumbnail'] ?? null;
                        if (is_string($thumb) && $thumb !== '') {
                            $urlLimpia = preg_replace('/^http:\/\//i', 'https://', $thumb) ?? $thumb;
                            $portadaUrl = str_replace('&edge=curl', '', $urlLimpia);
                            $aporto = true;
                        }
                    }

                    if ($aporto) {
                        $fuentes[] = 'Google Books';
                    }
                }
            }
        } catch (Throwable) {
            // Continuamos con Open Library como respaldo.
        }

        // 2. Open Library si falta algún campo
        if ($titulo === null || $autor === null || $descripcion === null || $portadaUrl === null) {
            try {
                $bibkey = "ISBN:{$isbnLimpio}";
                $olResp = Http::timeout(5)->get('https://openlibrary.org/api/books', [
                    'bibkeys' => $bibkey,
                    'format' => 'json',
                    'jscmd' => 'data',
                ]);

                if ($olResp->successful()) {
                    $data = $olResp->json($bibkey);
                    if (is_array($data)) {
                        $aporto = false;

                        if ($titulo === null && isset($data['title']) && is_string($data['title'])) {
                            $rawTitulo = trim($data['title']);
                            $rawSubtitulo = isset($data['subtitle']) && is_string($data['subtitle']) ? trim($data['subtitle']) : '';
                            if ($rawTitulo !== '') {
                                $titulo = $rawSubtitulo !== '' ? "{$rawTitulo}: {$rawSubtitulo}" : $rawTitulo;
                                $aporto = true;
                            }
                        }

                        if ($autor === null && ! empty($data['authors']) && is_array($data['authors'])) {
                            $autores = [];
                            foreach ($data['authors'] as $item) {
                                if (is_array($item) && isset($item['name']) && is_string($item['name'])) {
                                    $nombre = trim($item['name']);
                                    if ($nombre !== '') {
                                        $autores[] = $nombre;
                                    }
                                }
                            }
                            if (! empty($autores)) {
                                $autor = implode(', ', $autores);
                                $aporto = true;
                            }
                        }

                        if ($descripcion === null) {
                            $textoOl = null;
                            if (! empty($data['excerpts']) && is_array($data['excerpts'])) {
                                $first = $data['excerpts'][0]['text'] ?? null;
                                if (is_string($first)) {
                                    $textoOl = $first;
                                }
                            }
                            if ($textoOl === null && isset($data['notes'])) {
                                $textoOl = is_string($data['notes'])
                                    ? $data['notes']
                                    : (is_array($data['notes']) && isset($data['notes']['value']) && is_string($data['notes']['value'])
                                        ? $data['notes']['value']
                                        : null);
                            }
                            if ($textoOl === null && isset($data['description'])) {
                                $textoOl = is_string($data['description'])
                                    ? $data['description']
                                    : (is_array($data['description']) && isset($data['description']['value']) && is_string($data['description']['value'])
                                        ? $data['description']['value']
                                        : null);
                            }
                            if ($textoOl !== null) {
                                $descLimpia = $this->limpiarTextoExterno($textoOl);
                                if ($descLimpia !== '') {
                                    $descripcion = $descLimpia;
                                    $aporto = true;
                                }
                            }
                        }

                        if ($portadaUrl === null && isset($data['cover']) && is_array($data['cover'])) {
                            $cover = $data['cover']['large'] ?? $data['cover']['medium'] ?? $data['cover']['small'] ?? null;
                            if (is_string($cover) && trim($cover) !== '') {
                                $portadaUrl = preg_replace('/^http:\/\//i', 'https://', trim($cover)) ?? trim($cover);
                                $aporto = true;
                            }
                        }

                        if ($aporto) {
                            $fuentes[] = 'Open Library';
                        }
                    }
                }
            } catch (Throwable) {
                // Sin datos adicionales en Open Library.
            }
        }

        // 3. Reutilizar búsqueda directa de portada si aún falta
        if ($portadaUrl === null) {
            $busquedaPortada = $this->buscarPortadaExterna($isbnLimpio);
            if ($busquedaPortada['encontrada'] && is_string($busquedaPortada['portada_url'])) {
                $portadaUrl = $busquedaPortada['portada_url'];
                if ($busquedaPortada['fuente'] !== null && ! in_array($busquedaPortada['fuente'], $fuentes, true)) {
                    $fuentes[] = $busquedaPortada['fuente'];
                }
            }
        }

        if ($titulo !== null) {
            $titulo = Str::limit($titulo, 200, '');
        }
        if ($autor !== null) {
            $autor = Str::limit($autor, 150, '');
        }
        if ($descripcion !== null) {
            $descripcion = Str::limit($descripcion, 2000, '');
        }

        $encontrada = $titulo !== null || $autor !== null || $descripcion !== null || $portadaUrl !== null;

        return [
            'encontrada' => $encontrada,
            'fuente' => ! empty($fuentes) ? implode(' / ', array_unique($fuentes)) : null,
            'titulo' => $titulo,
            'autor' => $autor,
            'descripcion' => $descripcion,
            'portada_url' => $portadaUrl,
        ];
    }

    private function limpiarTextoExterno(string $texto): string
    {
        $sinHtml = html_entity_decode(strip_tags($texto), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/\s+/u', ' ', $sinHtml));
    }

    private function normalizarIsbnCompacto(string $valor): string
    {
        $compacto = strtoupper((string) preg_replace('/[^0-9Xx]/', '', $valor));
        if (preg_match('/^(978|979)\d{15}$/', $compacto) === 1) {
            return substr($compacto, 0, 13);
        }

        return $compacto;
    }

    private function isbn10AIsbn13(string $isbn10): ?string
    {
        if (preg_match('/^\d{9}[\dX]$/', $isbn10) !== 1) {
            return null;
        }

        $base = '978'.substr($isbn10, 0, 9);
        $suma = 0;
        for ($i = 0; $i < 12; $i++) {
            $digito = (int) $base[$i];
            $suma += ($i % 2 === 0) ? $digito : ($digito * 3);
        }
        $check = (10 - ($suma % 10)) % 10;

        return $base.$check;
    }

    private function isbn13AIsbn10(string $isbn13): ?string
    {
        if (preg_match('/^978\d{10}$/', $isbn13) !== 1) {
            return null;
        }

        $base = substr($isbn13, 3, 9);
        $suma = 0;
        for ($i = 0; $i < 9; $i++) {
            $suma += (int) $base[$i] * (10 - $i);
        }
        $resto = 11 - ($suma % 11);
        $check = match ($resto) {
            10 => 'X',
            11 => '0',
            default => (string) $resto,
        };

        return $base.$check;
    }

    /**
     * Resuelve la ruta final de portada sin borrar aún la anterior (se elimina tras confirmar el guardado).
     *
     * @param  array<string, mixed>  $datos
     * @return array{portada_url: string|null, archivo_nuevo: string|null, reemplaza_anterior: bool}
     */
    private function prepararPortadaParaGuardar(
        array $datos,
        ?UploadedFile $portada,
        string $isbn,
        ?string $portadaActual = null
    ): array {
        if ($portada !== null) {
            $extension = $this->resolverExtensionSeguraArchivo($portada);
            $nombreArchivo = $this->generarNombreArchivoPortada($isbn, $extension);
            $ruta = Storage::disk('public')->putFileAs('portadas', $portada, $nombreArchivo);
            $rutaPublica = '/storage/'.$ruta;

            return [
                'portada_url' => $rutaPublica,
                'archivo_nuevo' => $rutaPublica,
                'reemplaza_anterior' => true,
            ];
        }

        if (! empty($datos['eliminar_portada'])) {
            return [
                'portada_url' => null,
                'archivo_nuevo' => null,
                'reemplaza_anterior' => true,
            ];
        }

        if (! array_key_exists('portada_url', $datos)) {
            return [
                'portada_url' => $portadaActual,
                'archivo_nuevo' => null,
                'reemplaza_anterior' => false,
            ];
        }

        $urlNueva = is_string($datos['portada_url']) ? trim($datos['portada_url']) : null;
        if ($urlNueva === '') {
            $urlNueva = null;
        }

        if ($urlNueva === null) {
            return [
                'portada_url' => null,
                'archivo_nuevo' => null,
                'reemplaza_anterior' => true,
            ];
        }

        if ($urlNueva === $portadaActual) {
            return [
                'portada_url' => $portadaActual,
                'archivo_nuevo' => null,
                'reemplaza_anterior' => false,
            ];
        }

        if (preg_match('/^https?:\/\//i', $urlNueva) === 1) {
            $rutaLocalDescargada = $this->descargarPortadaLocal($urlNueva, $isbn);
            if ($rutaLocalDescargada !== null) {
                return [
                    'portada_url' => $rutaLocalDescargada,
                    'archivo_nuevo' => $rutaLocalDescargada,
                    'reemplaza_anterior' => true,
                ];
            }
        }

        return [
            'portada_url' => $urlNueva,
            'archivo_nuevo' => null,
            'reemplaza_anterior' => true,
        ];
    }

    private function resolverExtensionSeguraArchivo(UploadedFile $portada): string
    {
        $extensionReal = strtolower((string) $portada->extension());
        if (! in_array($extensionReal, self::EXTENSIONES_PERMITIDAS, true)) {
            throw new HttpResponseException(response()->json([
                'message' => 'El formato real de la imagen de portada no está permitido (solo jpg, jpeg, png o webp).',
                'errors' => [
                    'portada' => ['El formato real de la imagen de portada debe ser jpg, jpeg, png o webp.'],
                ],
            ], Response::HTTP_UNPROCESSABLE_ENTITY));
        }

        return $extensionReal === 'jpeg' ? 'jpg' : $extensionReal;
    }

    private function descargarPortadaLocal(string $url, string $isbn): ?string
    {
        if (! UrlPortadaValida::esUrlExternaSegura($url)) {
            return null;
        }

        try {
            $response = Http::withOptions([
                'stream' => true,
                'allow_redirects' => [
                    'max' => 3,
                    'strict' => true,
                    'protocols' => ['http', 'https'],
                    'on_redirect' => function ($request, $resp, $uri): void {
                        if (! UrlPortadaValida::esUrlExternaSegura((string) $uri)) {
                            throw new \RuntimeException('Redirección bloqueada a host no permitido.');
                        }
                    },
                ],
            ])->timeout(6)->get($url);

            if (! $response->successful()) {
                return null;
            }

            $contentLengthHeader = $response->header('Content-Length');
            if (is_numeric($contentLengthHeader) && (int) $contentLengthHeader > self::MAX_BYTES_PORTADA) {
                return null;
            }

            $body = $this->leerCuerpoAcotado($response->toPsrResponse()->getBody(), self::MAX_BYTES_PORTADA);
            if ($body === null || $body === '') {
                return null;
            }

            $extension = $this->detectarExtensionImagenPorMagicBytes($body);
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

    private function leerCuerpoAcotado(\Psr\Http\Message\StreamInterface $stream, int $maxBytes): ?string
    {
        if ($stream->isSeekable()) {
            $stream->rewind();
        }

        $contenido = '';
        $leidos = 0;

        while (! $stream->eof()) {
            $chunk = $stream->read(8192);
            if ($chunk === '') {
                break;
            }

            $leidos += strlen($chunk);
            if ($leidos > $maxBytes) {
                return null;
            }

            $contenido .= $chunk;
        }

        return $contenido;
    }

    private function detectarExtensionImagenPorMagicBytes(string $bytes): ?string
    {
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = strtolower((string) $finfo->buffer($bytes));

        $extensionPorMime = match ($mime) {
            'image/jpeg', 'image/jpg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => null,
        };

        if ($extensionPorMime === null) {
            return null;
        }

        $infoImagen = @getimagesizefromstring($bytes);
        if (! is_array($infoImagen)) {
            return null;
        }

        $extensionPorTipo = match ($infoImagen[2] ?? null) {
            IMAGETYPE_JPEG => 'jpg',
            IMAGETYPE_PNG => 'png',
            IMAGETYPE_WEBP => 'webp',
            default => null,
        };

        if ($extensionPorTipo === null || $extensionPorTipo !== $extensionPorMime) {
            return null;
        }

        return $extensionPorTipo;
    }

    private function generarNombreArchivoPortada(string $isbn, string $extension): string
    {
        $slugIsbn = Str::slug($isbn) ?: 'libro';
        $ext = strtolower($extension);
        if (! in_array($ext, self::EXTENSIONES_PERMITIDAS, true)) {
            $ext = 'jpg';
        }
        if ($ext === 'jpeg') {
            $ext = 'jpg';
        }

        return "{$slugIsbn}-".Str::lower(Str::random(8)).".{$ext}";
    }

    private function eliminarArchivoPortadaLocal(?string $portadaUrl, ?int $excluirLibroId = null): void
    {
        if (! is_string($portadaUrl) || ! str_starts_with($portadaUrl, '/storage/portadas/')) {
            return;
        }

        if (! UrlPortadaValida::esRutaLocalSegura($portadaUrl)) {
            return;
        }

        $enUsoPorOtroLibro = Libro::query()
            ->where('portada_url', $portadaUrl)
            ->when($excluirLibroId !== null, fn (Builder $q) => $q->where('id', '!=', $excluirLibroId))
            ->exists();

        if ($enUsoPorOtroLibro) {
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
