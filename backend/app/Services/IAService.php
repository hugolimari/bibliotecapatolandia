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
     * Lista las predicciones de demanda guardadas, filtradas opcionalmente por periodo.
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

        return $query
            ->orderByDesc('periodo')
            ->orderByDesc('demanda_estimada')
            ->orderBy('libro_id')
            ->get();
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
     * @return array{respuesta: string, libros_recomendados: array<int, mixed>, sugerencias: array<int, string>, contexto: array<string, mixed>|null}
     */
    public function chat(string $mensaje, ?array $contexto = null): array
    {
        $payload = [
            'mensaje' => $mensaje,
            'tarifas' => config('tarifas'),
        ];

        if ($contexto !== null && $contexto !== []) {
            $payload['contexto'] = $contexto;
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
