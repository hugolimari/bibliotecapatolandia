<?php

namespace App\Services;

use App\Models\Caja;
use App\Models\MovimientoCaja;
use App\Models\PaseLectura;
use App\Models\PrestamoSala;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class PaseLecturaService
{
    public function __construct(
        private readonly ?HorarioAtencionService $horarioAtencionService = null
    ) {}

    private function horarios(): HorarioAtencionService
    {
        return $this->horarioAtencionService ?? app(HorarioAtencionService::class);
    }

    /**
     * Lista pases de lectura evaluando expiración perezosa y aplicando filtros opcionales.
     *
     * @param  array{estado?: string|null, tipo?: string|null, limit?: int|string|null, per_page?: int|string|null}  $filtros
     * @return Collection<int, PaseLectura>|LengthAwarePaginator
     */
    public function listar(array $filtros = []): Collection|LengthAwarePaginator
    {
        $ahora = CarbonImmutable::now();

        DB::transaction(function () use ($ahora): void {
            $candidatos = PaseLectura::query()
                ->whereIn('estado', ['emitido', 'activo', 'pausado'])
                ->where(function ($query) use ($ahora): void {
                    $query->where(function ($q) use ($ahora): void {
                        $q->whereNotNull('fecha_fin_vigencia')
                            ->where('fecha_fin_vigencia', '<', $ahora);
                    })->orWhere(function ($q): void {
                        $q->where('estado', 'activo')
                            ->where('tipo', 'por_hora')
                            ->whereNotNull('minutos_totales');
                    });
                })
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($candidatos as $pase) {
                $this->sincronizarExpiracion($pase, $ahora);
            }
        });

        $query = PaseLectura::query()
            ->with('usuario:id,nombre,email')
            ->when(! empty($filtros['estado']), fn ($q) => $q->where('estado', $filtros['estado']))
            ->when(! empty($filtros['tipo']), fn ($q) => $q->where('tipo', $filtros['tipo']))
            ->orderByDesc('id');

        if (! empty($filtros['per_page'])) {
            return $query->paginate((int) $filtros['per_page']);
        }

        if (! empty($filtros['limit'])) {
            $query->limit((int) $filtros['limit']);
        }

        return $query->get();
    }

    /**
     * Emite un nuevo pase calculando tarifa y vigencia en servidor y abonando en caja abierta.
     *
     * @param  array{tipo: string, usuario_id?: int|null, nombre_visitante?: string|null, minutos_totales?: int|string|null, metodo_pago?: string|null}  $datos
     */
    public function emitir(User $emisor, array $datos): PaseLectura
    {
        return DB::transaction(function () use ($emisor, $datos): PaseLectura {
            $caja = Caja::query()
                ->where('empleado_id', $emisor->id)
                ->where('abierta', true)
                ->lockForUpdate()
                ->first();

            if ($caja === null) {
                throw new HttpResponseException(response()->json([
                    'message' => 'Debes tener una caja abierta para emitir pases de lectura.',
                ], Response::HTTP_UNPROCESSABLE_ENTITY));
            }

            $ahora = CarbonImmutable::now();
            $tipo = $datos['tipo'];
            $tarifaYVentana = $this->resolverTarifaYVigencia($tipo, $datos['minutos_totales'] ?? null, $ahora);
            $codigo = $this->generarCodigoUnico();
            $metodoPago = $datos['metodo_pago'] ?? 'efectivo';

            $pase = PaseLectura::create([
                'codigo' => $codigo,
                'usuario_id' => $datos['usuario_id'] ?? null,
                'nombre_visitante' => $datos['nombre_visitante'] ?? null,
                'tipo' => $tipo,
                'tarifa' => $tarifaYVentana['tarifa'],
                'estado' => 'emitido',
                'minutos_totales' => $tarifaYVentana['minutos_totales'],
                'minutos_consumidos' => 0,
                'fecha_inicio_vigencia' => $tarifaYVentana['fecha_inicio_vigencia'],
                'fecha_fin_vigencia' => $tarifaYVentana['fecha_fin_vigencia'],
                'ultima_entrada_at' => null,
            ]);

            $etiquetaTipo = match ($tipo) {
                'por_hora' => 'por hora',
                'por_dia' => 'hasta el cierre',
                'mensual' => 'mensual',
                default => $tipo,
            };

            MovimientoCaja::create([
                'caja_id' => $caja->id,
                'tipo_movimiento' => 'ingreso',
                'origen_tipo' => 'pase_lectura',
                'origen_id' => $pase->id,
                'monto' => $tarifaYVentana['tarifa'],
                'metodo_pago' => $metodoPago,
                'descripcion' => "Pase lectura {$codigo} ({$etiquetaTipo})",
                'created_at' => $ahora,
            ]);

            return $pase->refresh()->load('usuario:id,nombre,email');
        });
    }

    /**
     * Consulta un pase por código evaluando expiración perezosa bajo bloqueo transaccional.
     */
    public function consultarPorCodigo(string $codigo): PaseLectura
    {
        return DB::transaction(function () use ($codigo): PaseLectura {
            $pase = PaseLectura::query()
                ->where('codigo', $codigo)
                ->lockForUpdate()
                ->firstOrFail();

            $this->sincronizarExpiracion($pase, CarbonImmutable::now());

            return $pase->refresh()->load('usuario:id,nombre,email');
        });
    }

    /**
     * Valida e inicia/reanuda el ingreso a sala de lectura según la máquina de estados.
     *
     * @return array{permitido: bool, mensaje: string, pase: PaseLectura}
     */
    public function validarIngreso(string $codigo): array
    {
        return DB::transaction(function () use ($codigo): array {
            $pase = PaseLectura::query()
                ->where('codigo', $codigo)
                ->lockForUpdate()
                ->firstOrFail();

            $ahora = CarbonImmutable::now();
            $this->sincronizarExpiracion($pase, $ahora);

            if ($pase->estado === 'cancelado') {
                return [
                    'permitido' => false,
                    'mensaje' => 'El pase ha sido cancelado.',
                    'pase' => $pase->load('usuario:id,nombre,email'),
                ];
            }

            if ($pase->estado === 'expirado') {
                return [
                    'permitido' => false,
                    'mensaje' => 'El pase ha expirado.',
                    'pase' => $pase->load('usuario:id,nombre,email'),
                ];
            }

            if ($pase->estado === 'activo') {
                if ($pase->tipo === 'por_hora') {
                    return [
                        'permitido' => false,
                        'mensaje' => 'El pase por hora ya se encuentra activo en sala.',
                        'pase' => $pase->load('usuario:id,nombre,email'),
                    ];
                }

                $pase->ultima_entrada_at = $ahora;
                $pase->save();

                return [
                    'permitido' => true,
                    'mensaje' => 'Ingreso permitido.',
                    'pase' => $pase->refresh()->load('usuario:id,nombre,email'),
                ];
            }

            if ($pase->fecha_inicio_vigencia === null) {
                $pase->fecha_inicio_vigencia = $ahora;
            }

            $pase->ultima_entrada_at = $ahora;
            $pase->estado = 'activo';
            $pase->save();

            return [
                'permitido' => true,
                'mensaje' => 'Ingreso permitido.',
                'pase' => $pase->refresh()->load('usuario:id,nombre,email'),
            ];
        });
    }

    /**
     * Registra la salida temporal de un pase por hora acumulando minutos consumidos.
     */
    public function pausar(string $codigo): PaseLectura
    {
        $resultado = DB::transaction(function () use ($codigo): array {
            $pase = PaseLectura::query()
                ->where('codigo', $codigo)
                ->lockForUpdate()
                ->firstOrFail();

            $estadoPrevio = $pase->estado;
            $ahora = CarbonImmutable::now();
            $this->sincronizarExpiracion($pase, $ahora);

            if ($pase->tipo !== 'por_hora') {
                return [
                    'error' => 'Solo los pases por hora pueden pausarse.',
                    'pase' => $pase,
                ];
            }

            if ($pase->estado === 'expirado' && $estadoPrevio === 'activo') {
                return [
                    'error' => null,
                    'pase' => $pase->refresh()->load('usuario:id,nombre,email'),
                ];
            }

            if ($pase->estado !== 'activo') {
                return [
                    'error' => 'Solo se puede pausar un pase en estado activo.',
                    'pase' => $pase,
                ];
            }

            $librosSinDevolver = PrestamoSala::query()
                ->where('pase_lectura_id', $pase->id)
                ->where('estado', 'prestado')
                ->count();

            if ($librosSinDevolver > 0) {
                return [
                    'error' => "Este pase tiene {$librosSinDevolver} libro(s) sin devolver en sala. Registra la devolución antes de pausar.",
                    'pase' => $pase,
                ];
            }

            $minutosTranscurridos = $this->calcularMinutosTranscurridos($pase->ultima_entrada_at, $ahora);
            $nuevosConsumidos = $pase->minutos_consumidos + $minutosTranscurridos;

            if ($pase->minutos_totales !== null && $nuevosConsumidos >= $pase->minutos_totales) {
                $pase->minutos_consumidos = $pase->minutos_totales;
                $pase->estado = 'expirado';
            } else {
                $pase->minutos_consumidos = $nuevosConsumidos;
                $pase->estado = 'pausado';
            }

            $pase->save();

            return [
                'error' => null,
                'pase' => $pase->refresh()->load('usuario:id,nombre,email'),
            ];
        });

        if ($resultado['error'] !== null) {
            throw new HttpResponseException(response()->json([
                'message' => $resultado['error'],
            ], Response::HTTP_UNPROCESSABLE_ENTITY));
        }

        return $resultado['pase'];
    }

    /**
     * Anula administrativamente un pase no finalizado.
     */
    public function cancelar(string $codigo): PaseLectura
    {
        $resultado = DB::transaction(function () use ($codigo): array {
            $pase = PaseLectura::query()
                ->where('codigo', $codigo)
                ->lockForUpdate()
                ->firstOrFail();

            $this->sincronizarExpiracion($pase, CarbonImmutable::now());

            if (in_array($pase->estado, ['cancelado', 'expirado'], true)) {
                return [
                    'error' => "No se puede cancelar un pase en estado {$pase->estado}.",
                    'pase' => $pase,
                ];
            }

            $librosSinDevolver = PrestamoSala::query()
                ->where('pase_lectura_id', $pase->id)
                ->where('estado', 'prestado')
                ->count();

            if ($librosSinDevolver > 0) {
                return [
                    'error' => "Este pase tiene {$librosSinDevolver} libro(s) sin devolver en sala. Registra la devolución antes de cancelar.",
                    'pase' => $pase,
                ];
            }

            $pase->estado = 'cancelado';
            $pase->save();

            return [
                'error' => null,
                'pase' => $pase->refresh()->load('usuario:id,nombre,email'),
            ];
        });

        if ($resultado['error'] !== null) {
            throw new HttpResponseException(response()->json([
                'message' => $resultado['error'],
            ], Response::HTTP_UNPROCESSABLE_ENTITY));
        }

        return $resultado['pase'];
    }

    /**
     * Evalúa y persiste la expiración perezosa de un pase bloqueado dentro de una transacción.
     */
    public function sincronizarExpiracion(PaseLectura $pase, CarbonImmutable $ahora): void
    {
        if (! in_array($pase->estado, ['emitido', 'activo', 'pausado'], true)) {
            return;
        }

        $consumidoProyectado = $pase->minutos_consumidos;

        if ($pase->estado === 'activo' && $pase->tipo === 'por_hora' && $pase->minutos_totales !== null) {
            $minutosTranscurridos = $this->calcularMinutosTranscurridos($pase->ultima_entrada_at, $ahora);
            $consumidoProyectado = $pase->minutos_consumidos + $minutosTranscurridos;

            if ($consumidoProyectado >= $pase->minutos_totales) {
                $pase->minutos_consumidos = $pase->minutos_totales;
                $pase->estado = 'expirado';
                $pase->save();

                return;
            }
        }

        if ($pase->fecha_fin_vigencia !== null && $ahora->greaterThan($pase->fecha_fin_vigencia)) {
            if ($pase->estado === 'activo' && $pase->tipo === 'por_hora' && $pase->minutos_totales !== null) {
                $pase->minutos_consumidos = min($pase->minutos_totales, $consumidoProyectado);
            }

            $pase->estado = 'expirado';
            $pase->save();
        }
    }

    /**
     * Calcula tarifa, minutos totales y ventana inicial de vigencia según config/tarifas.php.
     *
     * @return array{tarifa: string, minutos_totales: int|null, fecha_inicio_vigencia: CarbonImmutable|null, fecha_fin_vigencia: CarbonImmutable}
     */
    private function resolverTarifaYVigencia(string $tipo, int|string|null $minutosSolicitados, CarbonImmutable $ahora): array
    {
        if ($tipo === 'mensual') {
            return [
                'tarifa' => bcadd((string) config('tarifas.mensual', '100.00'), '0', 2),
                'minutos_totales' => null,
                'fecha_inicio_vigencia' => $ahora,
                'fecha_fin_vigencia' => $ahora->addDays((int) config('tarifas.dias_mensual', 30)),
            ];
        }

        $horario = $this->horarios()->paraFecha($ahora);
        if (! $horario->abierto) {
            throw new HttpResponseException(response()->json([
                'message' => "La sala de lectura está cerrada los {$horario->nombre_dia}. Este pase solo vale en días de atención y no se guarda para otro día.",
            ], Response::HTTP_UNPROCESSABLE_ENTITY));
        }

        $todoElDia = (bool) $horario->abierto_todo_el_dia;
        $horaCierre = $horario->horaCierreEfectiva();
        $horaApertura = $horario->horaAperturaEfectiva();
        $finVigencia = $todoElDia
            ? $ahora->setTime(23, 59, 59)
            : $ahora->setTimeFromTimeString($horaCierre);
        $inicioApertura = $todoElDia
            ? $ahora->startOfDay()
            : $ahora->setTimeFromTimeString($horaApertura);
        $horaCierreCorta = substr($horaCierre, 0, 5);
        $horaAperturaCorta = substr($horaApertura, 0, 5);

        if (! $todoElDia && $ahora->lessThan($inicioApertura)) {
            throw new HttpResponseException(response()->json([
                'message' => "La sala de lectura abre hoy a las {$horaAperturaCorta}. Vuelve en horario de atención para emitir este pase.",
            ], Response::HTTP_UNPROCESSABLE_ENTITY));
        }

        if (! $todoElDia && $ahora->greaterThanOrEqualTo($finVigencia)) {
            throw new HttpResponseException(response()->json([
                'message' => "La sala de lectura ya cerró hoy ({$horaCierreCorta}). Este pase solo vale hasta el cierre del mismo día y no se guarda para mañana.",
            ], Response::HTTP_UNPROCESSABLE_ENTITY));
        }

        return match ($tipo) {
            'por_hora' => (function () use ($minutosSolicitados, $ahora, $finVigencia, $horaCierreCorta, $todoElDia): array {
                $minutos = (int) $minutosSolicitados;
                $minutosRestantes = max(0, (int) floor(($finVigencia->getTimestamp() - $ahora->getTimestamp()) / 60));

                if ($minutosRestantes < $minutos) {
                    throw new HttpResponseException(response()->json([
                        'message' => "Solo quedan {$minutosRestantes} min antes del cierre de hoy ({$horaCierreCorta}). Elige una duración menor o un pase hasta el cierre; el tiempo no se traslada al día siguiente.",
                    ], Response::HTTP_UNPROCESSABLE_ENTITY));
                }

                $horasCobradas = (int) ceil($minutos / 60);
                $tarifaHora = bcadd((string) config('tarifas.por_hora', '5.00'), '0', 2);

                return [
                    'tarifa' => bcmul($tarifaHora, (string) $horasCobradas, 2),
                    'minutos_totales' => $minutos,
                    'fecha_inicio_vigencia' => null,
                    'fecha_fin_vigencia' => $finVigencia,
                ];
            })(),
            'por_dia' => [
                'tarifa' => bcadd((string) config('tarifas.por_dia', '15.00'), '0', 2),
                'minutos_totales' => null,
                'fecha_inicio_vigencia' => $ahora,
                'fecha_fin_vigencia' => $finVigencia,
            ],
        };
    }

    private function generarCodigoUnico(): string
    {
        do {
            $codigo = 'PL-'.Str::upper(Str::random(8));
        } while (PaseLectura::query()->where('codigo', $codigo)->exists());

        return $codigo;
    }

    public function calcularMinutosTranscurridos(?CarbonImmutable $ultimaEntradaAt, CarbonImmutable $ahora): int
    {
        if ($ultimaEntradaAt === null) {
            return 0;
        }

        return max(0, (int) floor(($ahora->getTimestamp() - $ultimaEntradaAt->getTimestamp()) / 60));
    }
}
