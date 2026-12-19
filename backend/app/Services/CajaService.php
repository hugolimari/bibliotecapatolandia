<?php

namespace App\Services;

use App\Models\Caja;
use App\Models\MovimientoCaja;
use App\Models\Turno;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class CajaService
{
    public const TOLERANCIA_TURNO_MINUTOS = 15;
    /**
     * Obtiene la caja abierta actual del empleado autenticado o null si no tiene una.
     */
    public function obtenerCajaActual(User $empleado): ?Caja
    {
        return Caja::query()
            ->where('empleado_id', $empleado->id)
            ->where('abierta', true)
            ->first();
    }

    /**
     * Verifica si el empleado tiene un turno asignado que cubra el instante indicado (±15 min).
     */
    public function estaEnTurnoActivo(User $empleado, CarbonImmutable $ahora): bool
    {
        if ($empleado->rol !== 'cajero') {
            return true;
        }

        $desde = $ahora->subDay()->toDateString();
        $hasta = $ahora->addDay()->toDateString();
        $tz = $ahora->getTimezone();

        $turnos = Turno::query()
            ->where('empleado_id', $empleado->id)
            ->whereDate('fecha', '>=', $desde)
            ->whereDate('fecha', '<=', $hasta)
            ->get(['fecha', 'hora_inicio', 'hora_fin']);

        foreach ($turnos as $turno) {
            $fechaStr = substr((string) $turno->getRawOriginal('fecha'), 0, 10);
            $inicio = CarbonImmutable::parse("{$fechaStr} {$turno->hora_inicio}", $tz)
                ->subMinutes(self::TOLERANCIA_TURNO_MINUTOS);
            $fin = CarbonImmutable::parse("{$fechaStr} {$turno->hora_fin}", $tz)
                ->addMinutes(self::TOLERANCIA_TURNO_MINUTOS);

            if ($ahora->betweenIncluded($inicio, $fin)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Abre una nueva caja para el empleado si no posee otra abierta.
     * Para cajeros fuera de turno (±15 min) exige observacion_apertura.
     */
    public function abrir(User $empleado, string $montoInicial, ?string $observacionApertura = null): Caja
    {
        try {
            return DB::transaction(function () use ($empleado, $montoInicial, $observacionApertura): Caja {
                $existeAbierta = Caja::query()
                    ->where('empleado_id', $empleado->id)
                    ->where('abierta', true)
                    ->exists();

                if ($existeAbierta) {
                    throw new HttpResponseException(response()->json([
                        'message' => 'Ya tienes una caja abierta actualmente.',
                    ], Response::HTTP_UNPROCESSABLE_ENTITY));
                }

                $ahora = CarbonImmutable::now();
                $fueraDeTurno = $empleado->rol === 'cajero' && ! $this->estaEnTurnoActivo($empleado, $ahora);
                $observacionLimpia = $observacionApertura !== null ? trim($observacionApertura) : '';

                if ($fueraDeTurno && mb_strlen($observacionLimpia) < 5) {
                    throw ValidationException::withMessages([
                        'observacion_apertura' => [
                            'Estás abriendo caja fuera de tu turno asignado. Indica brevemente el motivo (mínimo 5 caracteres).',
                        ],
                    ]);
                }

                $caja = Caja::create([
                    'empleado_id' => $empleado->id,
                    'fecha_apertura' => $ahora,
                    'monto_inicial' => bcadd($montoInicial, '0', 2),
                    'abierta' => true,
                    'fuera_de_turno' => $fueraDeTurno,
                    'observacion_apertura' => $fueraDeTurno ? $observacionLimpia : null,
                ]);

                return $caja->refresh();
            });
        } catch (UniqueConstraintViolationException) {
            throw new HttpResponseException(response()->json([
                'message' => 'Ya tienes una caja abierta actualmente.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY));
        }
    }

    /**
     * Lista los movimientos registrados en una caja.
     *
     * @return Collection<int, MovimientoCaja>
     */
    public function listarMovimientos(Caja $caja, User $actor): Collection
    {
        $this->autorizarAccesoCaja($caja, $actor, 'No tienes autorización para consultar los movimientos de esta caja.');

        return MovimientoCaja::query()
            ->where('caja_id', $caja->id)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();
    }

    /**
     * Registra un egreso o ajuste manual sobre una caja abierta.
     *
     * @param  array<string, mixed>  $datos
     */
    public function registrarMovimientoManual(Caja $caja, User $actor, array $datos): MovimientoCaja
    {
        return DB::transaction(function () use ($caja, $actor, $datos): MovimientoCaja {
            $cajaBloqueada = Caja::query()
                ->whereKey($caja->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->autorizarAccesoCaja($cajaBloqueada, $actor, 'No tienes autorización para registrar movimientos en esta caja.');

            if (! $cajaBloqueada->abierta) {
                throw new HttpResponseException(response()->json([
                    'message' => 'No se pueden registrar movimientos en una caja cerrada.',
                ], Response::HTTP_UNPROCESSABLE_ENTITY));
            }

            // En BD tipo_movimiento solo admite 'ingreso' o 'egreso'; un 'ajuste' manual positivo se persiste como 'ingreso' con origen_tipo='ajuste'.
            $tipoMovimientoDb = $datos['tipo_movimiento'] === 'egreso' ? 'egreso' : 'ingreso';

            $movimiento = MovimientoCaja::create([
                'caja_id' => $cajaBloqueada->id,
                'tipo_movimiento' => $tipoMovimientoDb,
                'origen_tipo' => 'ajuste',
                'origen_id' => null,
                'monto' => bcadd((string) $datos['monto'], '0', 2),
                'metodo_pago' => $datos['metodo_pago'] ?? 'efectivo',
                'descripcion' => $datos['descripcion'] ?? null,
                'created_at' => CarbonImmutable::now(),
            ]);

            return $movimiento->refresh();
        });
    }

    /**
     * Cierra transaccionalmente la caja calculando arqueo en efectivo y desglose por método de pago.
     *
     * @return array<string, mixed>
     */
    public function cerrar(Caja $caja, User $actor, string $montoFinalDeclarado): array
    {
        return DB::transaction(function () use ($caja, $actor, $montoFinalDeclarado): array {
            $cajaBloqueada = Caja::query()
                ->whereKey($caja->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->autorizarAccesoCaja($cajaBloqueada, $actor, 'No tienes autorización para cerrar esta caja.');

            if (! $cajaBloqueada->abierta) {
                throw new HttpResponseException(response()->json([
                    'message' => 'La caja ya se encuentra cerrada.',
                ], Response::HTTP_UNPROCESSABLE_ENTITY));
            }

            $movimientos = MovimientoCaja::query()
                ->where('caja_id', $cajaBloqueada->id)
                ->get();

            $ingresosEfectivo = '0.00';
            $egresosEfectivo = '0.00';
            $desglosePorMetodo = [];

            foreach ($movimientos as $movimiento) {
                $metodo = $movimiento->metodo_pago !== '' ? $movimiento->metodo_pago : 'efectivo';
                $monto = bcadd((string) $movimiento->monto, '0', 2);

                if (! isset($desglosePorMetodo[$metodo])) {
                    $desglosePorMetodo[$metodo] = [
                        'ingresos' => '0.00',
                        'egresos' => '0.00',
                        'neto' => '0.00',
                    ];
                }

                if ($movimiento->tipo_movimiento === 'ingreso') {
                    $desglosePorMetodo[$metodo]['ingresos'] = bcadd($desglosePorMetodo[$metodo]['ingresos'], $monto, 2);

                    if ($metodo === 'efectivo') {
                        $ingresosEfectivo = bcadd($ingresosEfectivo, $monto, 2);
                    }
                } else {
                    $desglosePorMetodo[$metodo]['egresos'] = bcadd($desglosePorMetodo[$metodo]['egresos'], $monto, 2);

                    if ($metodo === 'efectivo') {
                        $egresosEfectivo = bcadd($egresosEfectivo, $monto, 2);
                    }
                }
            }

            foreach ($desglosePorMetodo as $metodo => $totales) {
                $desglosePorMetodo[$metodo]['neto'] = bcsub($totales['ingresos'], $totales['egresos'], 2);
            }

            $montoEsperado = bcsub(
                bcadd((string) $cajaBloqueada->monto_inicial, $ingresosEfectivo, 2),
                $egresosEfectivo,
                2
            );
            $declarado = bcadd($montoFinalDeclarado, '0', 2);
            $diferencia = bcsub($declarado, $montoEsperado, 2);

            $cajaBloqueada->update([
                'fecha_cierre' => CarbonImmutable::now(),
                'monto_esperado' => $montoEsperado,
                'monto_final_declarado' => $declarado,
                'abierta' => false,
            ]);

            $cajaBloqueada->refresh();

            return [
                'caja' => $cajaBloqueada,
                'monto_inicial' => (string) $cajaBloqueada->monto_inicial,
                'ingresos_efectivo' => $ingresosEfectivo,
                'egresos_efectivo' => $egresosEfectivo,
                'monto_esperado' => $montoEsperado,
                'monto_final_declarado' => $declarado,
                'diferencia' => $diferencia,
                'desglose_por_metodo' => (object) $desglosePorMetodo,
            ];
        });
    }

    private function autorizarAccesoCaja(Caja $caja, User $actor, string $mensaje): void
    {
        if ($actor->rol !== 'gerente' && $caja->empleado_id !== $actor->id) {
            throw new HttpResponseException(response()->json([
                'message' => $mensaje,
            ], Response::HTTP_FORBIDDEN));
        }
    }
}
