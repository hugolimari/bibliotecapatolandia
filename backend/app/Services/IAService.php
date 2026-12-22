<?php

namespace App\Services;

use App\Models\Libro;
use App\Models\PrediccionDemanda;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpFoundation\Response;

class IAService
{
    /**
     * Lista las predicciones de demanda guardadas enriquecidas con cobertura, rango estimado,
     * variación vs promedio 3m, sugerencia de compra y explicación legible (sin alterar el esquema).
     *
     * @return Collection<int, PrediccionDemanda>
     */
    public function listarPredicciones(?string $periodo = null): Collection
    {
        $query = PrediccionDemanda::query()
            ->with('libro:id,isbn,titulo,autor,categoria,precio_venta,stock_venta,stock_sala');

        if ($periodo !== null && trim($periodo) !== '') {
            $query->where('periodo', trim($periodo));
        }

        $predicciones = $query
            ->orderByDesc('periodo')
            ->orderByDesc('demanda_estimada')
            ->orderBy('libro_id')
            ->get();

        return $this->enriquecerPredicciones($predicciones);
    }

    /**
     * Calcula métricas operativas derivadas de `detalle_ventas` y `libros` para cada predicción.
     *
     * @param  Collection<int, PrediccionDemanda>  $predicciones
     * @return Collection<int, PrediccionDemanda>
     */
    private function enriquecerPredicciones(Collection $predicciones): Collection
    {
        if ($predicciones->isEmpty()) {
            return $predicciones;
        }

        $libroIds = $predicciones->pluck('libro_id')->unique()->values()->all();
        $hace90Dias = CarbonImmutable::now()->subDays(90)->toDateTimeString();

        $ventas90 = DB::table('detalle_ventas')
            ->join('ventas', 'ventas.id', '=', 'detalle_ventas.venta_id')
            ->whereIn('detalle_ventas.libro_id', $libroIds)
            ->where('ventas.fecha', '>=', $hace90Dias)
            ->groupBy('detalle_ventas.libro_id')
            ->selectRaw('detalle_ventas.libro_id, COALESCE(SUM(detalle_ventas.cantidad), 0) AS unidades_90d')
            ->pluck('unidades_90d', 'libro_id');

        foreach ($predicciones as $pred) {
            $demanda = max(0, (int) $pred->demanda_estimada);
            $confianza = (float) $pred->confianza;
            $stockVenta = $pred->libro ? max(0, (int) $pred->libro->stock_venta) : 0;

            $unidades90 = (int) ($ventas90[$pred->libro_id] ?? 0);
            $promedio3m = round($unidades90 / 3, 1);

            // Intervalo derivado del nivel de confianza cuando no hay residual persistido
            $incertidumbre = max(0.10, (100.0 - $confianza) / 100.0);
            $margen = $demanda > 0 ? max(1, (int) round($demanda * $incertidumbre * 0.65)) : ($unidades90 === 0 ? 1 : 0);
            $rangoBajo = max(0, $demanda - $margen);
            $rangoAlto = max($rangoBajo, $demanda + $margen);

            $tasaDiaria = $demanda > 0 ? ($demanda / 30.0) : 0.0;
            $diasCobertura = $tasaDiaria > 0 ? (int) floor($stockVenta / $tasaDiaria) : null;
            $objetivo45d = (int) ceil($demanda * 1.5);
            $cantidadSugerida = max(0, $objetivo45d - $stockVenta);

            $variacionPct = $promedio3m > 0
                ? round((($demanda - $promedio3m) / $promedio3m) * 100.0, 1)
                : null;

            $partes = [];
            if ($unidades90 === 0 && $stockVenta > 0) {
                $riesgo = 'sin_rotacion';
                $partes[] = "Sin ventas en 90 días con {$stockVenta} unid. en venta";
            } elseif ($demanda > $stockVenta && $diasCobertura !== null && $diasCobertura <= 15) {
                $riesgo = 'critico';
                $partes[] = "Riesgo alto: cobertura ~{$diasCobertura} días";
            } elseif ($demanda > $stockVenta) {
                $riesgo = 'alerta';
                $partes[] = $diasCobertura !== null ? "Cobertura ~{$diasCobertura} días" : 'Stock menor a la demanda';
            } else {
                $riesgo = 'ok';
                $partes[] = $diasCobertura !== null ? "Cobertura ~{$diasCobertura} días" : 'Stock cubierto';
            }

            if ($variacionPct !== null) {
                $signo = $variacionPct >= 0 ? '+' : '';
                $partes[] = "{$signo}{$variacionPct}% vs prom. 3m ({$promedio3m})";
            } elseif ($unidades90 === 0) {
                $partes[] = 'Respaldo por categoría';
            }

            $pred->setAttribute('rango_bajo', $rangoBajo);
            $pred->setAttribute('rango_alto', $rangoAlto);
            $pred->setAttribute('promedio_3m', $promedio3m);
            $pred->setAttribute('variacion_pct', $variacionPct);
            $pred->setAttribute('dias_cobertura', $diasCobertura);
            $pred->setAttribute('cantidad_sugerida_compra', $cantidadSugerida);
            $pred->setAttribute('riesgo_quiebre', $riesgo);
            $pred->setAttribute('explicacion', implode(' · ', $partes));
        }

        return $predicciones;
    }

    /**
     * Solicita predicciones al microservicio FastAPI y ejecuta upsert idempotente por (libro_id, periodo).
     *
     * @return Collection<int, PrediccionDemanda>
     */
    public function generarPredicciones(?string $periodoObjetivo = null): Collection
    {
        $periodo = ($periodoObjetivo !== null && trim($periodoObjetivo) !== '')
            ? trim($periodoObjetivo)
            : CarbonImmutable::now()->addMonthNoOverflow()->format('Y-m');

        try {
            $respuesta = $this->clienteFastApi(15)
                ->post($this->baseUrl().'/predict', [
                    'periodo_objetivo' => $periodo,
                ]);
        } catch (ConnectionException) {
            throw new HttpResponseException(response()->json([
                'message' => 'No se pudo conectar con el servicio de inteligencia artificial.',
            ], Response::HTTP_BAD_GATEWAY));
        }

        if ($respuesta->failed()) {
            throw new HttpResponseException(response()->json([
                'message' => 'El servicio de inteligencia artificial devolvió un error al generar predicciones.',
            ], Response::HTTP_BAD_GATEWAY));
        }

        $items = $respuesta->json();
        if (! is_array($items)) {
            throw new HttpResponseException(response()->json([
                'message' => 'Respuesta inválida del servicio de predicción de demanda.',
            ], Response::HTTP_BAD_GATEWAY));
        }

        $librosExistentes = Libro::query()
            ->pluck('id')
            ->flip();

        $ahora = CarbonImmutable::now()->toDateTimeString();
        $filas = [];

        foreach ($items as $item) {
            if (! is_array($item) || ! isset($item['libro_id'])) {
                continue;
            }

            $libroId = (int) $item['libro_id'];
            if (! $librosExistentes->has($libroId)) {
                continue;
            }

            $periodoItem = isset($item['periodo']) && is_string($item['periodo']) && trim($item['periodo']) !== ''
                ? trim($item['periodo'])
                : $periodo;

            $demanda = max(0, (int) ($item['demanda_estimada'] ?? 0));
            $confianza = $this->formatearConfianza($item['confianza'] ?? '50.00');

            $filas[] = [
                'libro_id' => $libroId,
                'periodo' => $periodoItem,
                'demanda_estimada' => $demanda,
                'confianza' => $confianza,
                'generado_en' => $ahora,
            ];
        }

        if ($filas !== []) {
            DB::transaction(function () use ($filas): void {
                PrediccionDemanda::upsert(
                    $filas,
                    ['libro_id', 'periodo'],
                    ['demanda_estimada', 'confianza', 'generado_en']
                );
            });
        }

        return $this->listarPredicciones($periodo);
    }

    /**
     * Reenvía la consulta conversacional, tarifas oficiales y contexto opcional al chatbot FastAPI.
     *
     * @param  array<string, mixed>|null  $contexto
     * @param  array<int, array{emisor: string, texto: string}>|null  $historial
     * @return array{respuesta: string, libros_recomendados: array<int, mixed>, sugerencias: array<int, string>, contexto: array<string, mixed>|null}
     */
    public function chat(string $mensaje, ?array $contexto = null, ?array $historial = null): array
    {
        $payload = [
            'mensaje' => $mensaje,
            'tarifas' => config('tarifas'),
            'horarios' => app(HorarioAtencionService::class)->paraApi(),
        ];

        if ($contexto !== null && $contexto !== []) {
            $payload['contexto'] = $contexto;
        }

        if ($historial !== null && $historial !== []) {
            $payload['historial'] = array_slice($historial, -6);
        }

        try {
            $respuesta = $this->clienteFastApi(10)
                ->post($this->baseUrl().'/chat', $payload);
        } catch (ConnectionException) {
            throw new HttpResponseException(response()->json([
                'message' => 'El servicio de asistente virtual no está disponible en este momento.',
            ], Response::HTTP_BAD_GATEWAY));
        }

        if ($respuesta->failed()) {
            throw new HttpResponseException(response()->json([
                'message' => 'El asistente virtual no pudo procesar la consulta en este momento.',
            ], Response::HTTP_BAD_GATEWAY));
        }

        $datos = $respuesta->json();
        if (! is_array($datos) || ! isset($datos['respuesta'])) {
            throw new HttpResponseException(response()->json([
                'message' => 'Respuesta inválida del asistente virtual.',
            ], Response::HTTP_BAD_GATEWAY));
        }

        $sugerencias = [];
        if (is_array($datos['sugerencias'] ?? null)) {
            foreach ($datos['sugerencias'] as $item) {
                if (is_string($item) && trim($item) !== '') {
                    $sugerencias[] = trim($item);
                }
            }
        }

        return [
            'respuesta' => (string) $datos['respuesta'],
            'libros_recomendados' => is_array($datos['libros_recomendados'] ?? null)
                ? $datos['libros_recomendados']
                : [],
            'sugerencias' => $sugerencias,
            'contexto' => is_array($datos['contexto'] ?? null)
                ? $datos['contexto']
                : null,
        ];
    }

    /**
     * Obtiene recomendaciones de co-compra ("frecuentemente vendidos juntos").
     *
     * @param  array<int, int>  $libroIds
     * @return array<int, mixed>
     */
    public function recomendacionesConjuntas(array $libroIds, int $limit = 3): array
    {
        try {
            $respuesta = $this->clienteFastApi(8)
                ->post($this->baseUrl().'/recommendations/together', [
                    'libro_ids' => array_values(array_map('intval', $libroIds)),
                    'limit' => $limit,
                ]);
        } catch (ConnectionException) {
            return [];
        }

        if ($respuesta->failed() || ! is_array($respuesta->json())) {
            return [];
        }

        return $respuesta->json();
    }

    /**
     * Consulta anomalías de caja, stock muerto y afluencia de sala para gerencia.
     *
     * @return array<string, mixed>
     */
    public function anomalias(): array
    {
        try {
            $respuesta = $this->clienteFastApi(10)
                ->get($this->baseUrl().'/insights/anomalias');
        } catch (ConnectionException) {
            throw new HttpResponseException(response()->json([
                'message' => 'El servicio de análisis inteligente no está disponible en este momento.',
            ], Response::HTTP_BAD_GATEWAY));
        }

        if ($respuesta->failed() || ! is_array($respuesta->json())) {
            throw new HttpResponseException(response()->json([
                'message' => 'No se pudieron obtener las alertas inteligentes en este momento.',
            ], Response::HTTP_BAD_GATEWAY));
        }

        return $respuesta->json();
    }

    /**
     * Responde preguntas ejecutivas de gerencia mediante plantillas SQL seguras en FastAPI.
     *
     * @return array<string, mixed>
     */
    public function copiloto(string $pregunta): array
    {
        try {
            $respuesta = $this->clienteFastApi(10)
                ->post($this->baseUrl().'/insights/copiloto', [
                    'pregunta' => $pregunta,
                ]);
        } catch (ConnectionException) {
            throw new HttpResponseException(response()->json([
                'message' => 'El copiloto gerencial no está disponible en este momento.',
            ], Response::HTTP_BAD_GATEWAY));
        }

        if ($respuesta->failed() || ! is_array($respuesta->json())) {
            throw new HttpResponseException(response()->json([
                'message' => 'El copiloto gerencial no pudo procesar la pregunta.',
            ], Response::HTTP_BAD_GATEWAY));
        }

        return $respuesta->json();
    }

    /**
     * Sugiere categoría, rango de precio competitivo y sinopsis limpia al dar de alta un libro.
     *
     * @return array<string, mixed>
     */
    public function sugerirLibro(string $titulo, string $autor = '', string $descripcion = ''): array
    {
        try {
            $respuesta = $this->clienteFastApi(10)
                ->post($this->baseUrl().'/libros/sugerir', [
                    'titulo' => $titulo,
                    'autor' => $autor,
                    'descripcion' => $descripcion,
                ]);
        } catch (ConnectionException) {
            throw new HttpResponseException(response()->json([
                'message' => 'El sugeridor inteligente no está disponible en este momento.',
            ], Response::HTTP_BAD_GATEWAY));
        }

        if ($respuesta->failed() || ! is_array($respuesta->json())) {
            throw new HttpResponseException(response()->json([
                'message' => 'No se pudieron generar sugerencias para el libro.',
            ], Response::HTTP_BAD_GATEWAY));
        }

        return $respuesta->json();
    }

    private function baseUrl(): string
    {
        return rtrim((string) config('services.fastapi.url', 'http://127.0.0.1:8001'), '/');
    }

    private function clienteFastApi(int $timeout): \Illuminate\Http\Client\PendingRequest
    {
        $cliente = Http::timeout($timeout)->acceptJson();
        $token = trim((string) config('services.fastapi.internal_token', ''));

        if ($token !== '') {
            $cliente = $cliente->withHeaders([
                'X-Internal-Token' => $token,
            ]);
        }

        return $cliente;
    }

    private function formatearConfianza(mixed $valor): string
    {
        $texto = trim((string) $valor);
        if ($texto === '' || ! is_numeric($texto)) {
            return '50.00';
        }

        $normalizado = bcadd($texto, '0', 2);

        if (bccomp($normalizado, '50.00', 2) < 0) {
            return '50.00';
        }

        if (bccomp($normalizado, '98.00', 2) > 0) {
            return '98.00';
        }

        return $normalizado;
    }
}
