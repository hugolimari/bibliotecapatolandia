<?php

namespace App\Services;

use App\Models\Libro;
use App\Models\PaseLectura;
use App\Models\PrestamoSala;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class PrestamoSalaService
{
    public function __construct(
        private readonly HorarioAtencionService $horarioAtencionService,
        private readonly PaseLecturaService $paseLecturaService
    ) {}

    /**
     * Lista préstamos en sala con filtros opcionales por estado, pase o texto de búsqueda.
     *
     * @param  array{estado?: string|null, pase_codigo?: string|null, solo_vencidos?: bool|int|string|null, q?: string|null}  $filtros
     * @return Collection<int, PrestamoSala>
     */
    public function listar(array $filtros = []): Collection
    {
        $ahora = CarbonImmutable::now();

        return PrestamoSala::query()
            ->with([
                'libro:id,isbn,titulo,autor,categoria,stock_sala,stock_venta',
                'paseLectura:id,codigo,tipo,estado,usuario_id,nombre_visitante,fecha_fin_vigencia',
                'paseLectura.usuario:id,nombre,email',
                'entregador:id,nombre',
                'receptor:id,nombre',
            ])
            ->when(! empty($filtros['estado']), fn ($q) => $q->where('estado', $filtros['estado']))
            ->when(! empty($filtros['solo_vencidos']), fn ($q) => $q
                ->where('estado', 'prestado')
                ->where('fecha_limite_devolucion', '<', $ahora))
            ->when(! empty($filtros['pase_codigo']), function ($q) use ($filtros): void {
                $codigoPase = strtoupper(trim((string) $filtros['pase_codigo']));
                $q->whereHas('paseLectura', fn ($pq) => $pq->where('codigo', $codigoPase));
            })
            ->when(! empty($filtros['q']), function ($q) use ($filtros): void {
                $termino = trim((string) $filtros['q']);
                $like = '%'.mb_strtolower($termino).'%';
                $q->where(function ($sub) use ($like, $termino): void {
                    $sub->whereRaw('LOWER(codigo) LIKE ?', [$like])
                        ->orWhereHas('paseLectura', fn ($pq) => $pq
                            ->whereRaw('LOWER(codigo) LIKE ?', [$like])
                            ->orWhereRaw('LOWER(COALESCE(nombre_visitante, \'\')) LIKE ?', [$like])
                            ->orWhereHas('usuario', fn ($uq) => $uq->whereRaw('LOWER(nombre) LIKE ?', [$like])))
                        ->orWhereHas('libro', fn ($lq) => $lq
                            ->whereRaw('LOWER(titulo) LIKE ?', [$like])
                            ->orWhereRaw('LOWER(isbn) LIKE ?', [$like]));
                    if (ctype_digit($termino)) {
                        $sub->orWhere('id', (int) $termino);
                    }
                });
            })
            ->orderByRaw("CASE WHEN estado = 'prestado' THEN 0 ELSE 1 END")
            ->orderByDesc('id')
            ->get();
    }

    /**
     * Consulta un préstamo por su código (PR-XXXXXXXX).
     */
    public function consultarPorCodigo(string $codigo): PrestamoSala
    {
        return PrestamoSala::query()
            ->with([
                'libro:id,isbn,titulo,autor,categoria,stock_sala,stock_venta',
                'paseLectura:id,codigo,tipo,estado,usuario_id,nombre_visitante,fecha_fin_vigencia',
                'paseLectura.usuario:id,nombre,email',
                'entregador:id,nombre',
                'receptor:id,nombre',
            ])
            ->where('codigo', strtoupper(trim($codigo)))
            ->firstOrFail();
    }

    /**
     * Registra un préstamo de lectura en sala validando horario de atención, pase activo y stock_sala.
     * Descuenta atómicamente 1 ejemplar de `stock_sala` y genera ticket con código escaneable PR-XXXXXXXX.
     *
     * @param  array{pase_codigo: string, libro_id: int, observaciones?: string|null}  $datos
     */
    public function prestar(User $staff, array $datos): PrestamoSala
    {
        return DB::transaction(function () use ($staff, $datos): PrestamoSala {
            $ahora = CarbonImmutable::now();

            // 1. Verificar horario de atención del negocio
            $horario = $this->horarioAtencionService->paraFecha($ahora);
            if (! $horario->abierto) {
                throw new HttpResponseException(response()->json([
                    'message' => "La sala de lectura está cerrada los {$horario->nombre_dia}. No se pueden registrar préstamos ahora.",
                ], Response::HTTP_UNPROCESSABLE_ENTITY));
            }

            $cierreHoy = $horario->abierto_todo_el_dia
                ? $ahora->setTime(23, 59, 59)
                : $ahora->setTimeFromTimeString($horario->horaCierreEfectiva());
            $aperturaHoy = $horario->abierto_todo_el_dia
                ? $ahora->startOfDay()
                : $ahora->setTimeFromTimeString($horario->horaAperturaEfectiva());

            if (! $horario->abierto_todo_el_dia && ($ahora->lessThan($aperturaHoy) || $ahora->greaterThanOrEqualTo($cierreHoy))) {
                $ap = substr($horario->horaAperturaEfectiva(), 0, 5);
                $ci = substr($horario->horaCierreEfectiva(), 0, 5);
                throw new HttpResponseException(response()->json([
                    'message' => "Fuera del horario de atención ({$ap}–{$ci}). Solo se prestan libros durante la jornada abierta.",
                ], Response::HTTP_UNPROCESSABLE_ENTITY));
            }

            // 2. Bloquear y validar pase de lectura
            $codigoPase = strtoupper(trim($datos['pase_codigo']));
            $pase = PaseLectura::query()
                ->where('codigo', $codigoPase)
                ->lockForUpdate()
                ->first();

            if ($pase === null) {
                throw new HttpResponseException(response()->json([
                    'message' => "No se encontró el pase {$codigoPase}.",
                ], Response::HTTP_UNPROCESSABLE_ENTITY));
            }

            $this->paseLecturaService->sincronizarExpiracion($pase, $ahora);

            if ($pase->estado !== 'activo') {
                $mensajes = [
                    'emitido' => 'El pase aún no ha ingresado a sala. Valida primero el ingreso del pase antes de prestar un libro.',
                    'pausado' => 'El pase está pausado. Reanuda el ingreso del lector antes de prestar un libro.',
                    'expirado' => 'El pase ya expiró y no permite préstamos en sala.',
                    'cancelado' => 'El pase está cancelado y no permite préstamos en sala.',
                ];

                throw new HttpResponseException(response()->json([
                    'message' => $mensajes[$pase->estado] ?? 'El pase no se encuentra activo en sala.',
                ], Response::HTTP_UNPROCESSABLE_ENTITY));
            }

            // 3. Calcular hora límite de devolución acorde al tiempo del pase y al cierre de hoy
            $fechaLimite = $cierreHoy;
            if ($pase->fecha_fin_vigencia !== null && $pase->fecha_fin_vigencia->lessThan($fechaLimite)) {
                $fechaLimite = $pase->fecha_fin_vigencia;
            }
            if ($pase->tipo === 'por_hora' && $pase->minutos_totales !== null) {
                $transcurridos = $this->paseLecturaService->calcularMinutosTranscurridos($pase->ultima_entrada_at, $ahora);
                $consumidosAhora = $pase->minutos_consumidos + $transcurridos;
                $restantes = max(0, $pase->minutos_totales - $consumidosAhora);
                if ($restantes <= 0) {
                    throw new HttpResponseException(response()->json([
                        'message' => 'El tiempo del pase por hora ya se agotó.',
                    ], Response::HTTP_UNPROCESSABLE_ENTITY));
                }
                $finPorTiempo = $ahora->addMinutes($restantes);
                if ($finPorTiempo->lessThan($fechaLimite)) {
                    $fechaLimite = $finPorTiempo;
                }
            }

            // 4. Bloquear libro y evitar préstamo duplicado del mismo título al mismo pase
            $libro = Libro::query()
                ->where('id', (int) $datos['libro_id'])
                ->lockForUpdate()
                ->first();

            if ($libro === null) {
                throw new HttpResponseException(response()->json([
                    'message' => 'El libro seleccionado no existe.',
                ], Response::HTTP_UNPROCESSABLE_ENTITY));
            }

            $yaPrestado = PrestamoSala::query()
                ->where('pase_lectura_id', $pase->id)
                ->where('libro_id', $libro->id)
                ->where('estado', 'prestado')
                ->exists();

            if ($yaPrestado) {
                throw new HttpResponseException(response()->json([
                    'message' => 'Este pase ya tiene prestado un ejemplar de este título sin devolver.',
                ], Response::HTTP_UNPROCESSABLE_ENTITY));
            }

            if ($libro->stock_sala <= 0) {
                throw new HttpResponseException(response()->json([
                    'message' => "No hay ejemplares disponibles en sala de lectura para \"{$libro->titulo}\".",
                ], Response::HTTP_UNPROCESSABLE_ENTITY));
            }

            // 5. Descontar exclusivamente stock_sala y emitir ticket PR-XXXXXXXX
            $libro->stock_sala = $libro->stock_sala - 1;
            $libro->save();

            $prestamo = PrestamoSala::create([
                'codigo' => $this->generarCodigoUnico(),
                'pase_lectura_id' => $pase->id,
                'libro_id' => $libro->id,
                'entregado_por' => $staff->id,
                'estado' => 'prestado',
                'fecha_prestamo' => $ahora,
                'fecha_limite_devolucion' => $fechaLimite,
                'observaciones' => isset($datos['observaciones']) && trim($datos['observaciones']) !== ''
                    ? trim($datos['observaciones'])
                    : null,
            ]);

            return $prestamo->refresh()->load([
                'libro:id,isbn,titulo,autor,categoria,stock_sala,stock_venta',
                'paseLectura:id,codigo,tipo,estado,usuario_id,nombre_visitante,fecha_fin_vigencia',
                'paseLectura.usuario:id,nombre,email',
                'entregador:id,nombre',
            ]);
        });
    }

    /**
     * Registra la devolución de un libro prestado y restituye atómicamente +1 en `stock_sala`.
     */
    public function devolver(User $staff, string $codigo, ?string $observaciones = null): PrestamoSala
    {
        return DB::transaction(function () use ($staff, $codigo, $observaciones): PrestamoSala {
            $prestamo = PrestamoSala::query()
                ->where('codigo', strtoupper(trim($codigo)))
                ->lockForUpdate()
                ->firstOrFail();

            if ($prestamo->estado === 'devuelto') {
                throw new HttpResponseException(response()->json([
                    'message' => "El préstamo {$prestamo->codigo} ya fue devuelto anteriormente.",
                ], Response::HTTP_UNPROCESSABLE_ENTITY));
            }

            $libro = Libro::query()
                ->where('id', $prestamo->libro_id)
                ->lockForUpdate()
                ->firstOrFail();

            $ahora = CarbonImmutable::now();
            $prestamo->estado = 'devuelto';
            $prestamo->fecha_devolucion = $ahora;
            $prestamo->recibido_por = $staff->id;
            if ($observaciones !== null && trim($observaciones) !== '') {
                $nota = trim($observaciones);
                $prestamo->observaciones = $prestamo->observaciones
                    ? mb_substr("{$prestamo->observaciones} | Devolución: {$nota}", 0, 255)
                    : mb_substr("Devolución: {$nota}", 0, 255);
            }
            $prestamo->save();

            $libro->stock_sala = $libro->stock_sala + 1;
            $libro->save();

            return $prestamo->refresh()->load([
                'libro:id,isbn,titulo,autor,categoria,stock_sala,stock_venta',
                'paseLectura:id,codigo,tipo,estado,usuario_id,nombre_visitante,fecha_fin_vigencia',
                'paseLectura.usuario:id,nombre,email',
                'entregador:id,nombre',
                'receptor:id,nombre',
            ]);
        });
    }

    private function generarCodigoUnico(): string
    {
        do {
            $codigo = 'PR-'.Str::upper(Str::random(8));
        } while (PrestamoSala::query()->where('codigo', $codigo)->exists());

        return $codigo;
    }
}
