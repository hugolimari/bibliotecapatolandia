<?php

namespace App\Services;

use App\Models\Caja;
use App\Models\Libro;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class ReporteService
{
    /**
     * Genera el reporte agregado de ventas por rango de fechas, método de pago, categoría y top libros.
     *
     * @param  array{desde?: string|null, hasta?: string|null}  $filtros
     * @return array<string, mixed>
     */
    public function ventas(array $filtros = []): array
    {
        [$desde, $hasta] = $this->parsearRangoFechas($filtros);

        $resumenVentas = $this->aplicarRangoFechas(DB::table('ventas'), 'ventas.fecha', $desde, $hasta)
            ->selectRaw('COUNT(*) as total_ventas, ROUND(COALESCE(SUM(total), 0), 2) as monto_total')
            ->first();

        $resumenUnidades = $this->aplicarRangoFechas(
            DB::table('detalle_ventas')->join('ventas', 'ventas.id', '=', 'detalle_ventas.venta_id'),
            'ventas.fecha',
            $desde,
            $hasta
        )
            ->selectRaw('COALESCE(SUM(detalle_ventas.cantidad), 0) as unidades_vendidas')
            ->first();

        $totalVentas = (int) ($resumenVentas->total_ventas ?? 0);
        $montoTotal = $this->formatearDecimal($resumenVentas->monto_total ?? '0');
        $unidadesVendidas = (int) ($resumenUnidades->unidades_vendidas ?? 0);
        $ticketPromedio = $totalVentas > 0
            ? bcdiv($montoTotal, (string) $totalVentas, 2)
            : '0.00';

        $porMetodoPago = $this->aplicarRangoFechas(DB::table('ventas'), 'ventas.fecha', $desde, $hasta)
            ->selectRaw('metodo_pago, COUNT(*) as cantidad_ventas, ROUND(COALESCE(SUM(total), 0), 2) as monto_total')
            ->groupBy('metodo_pago')
            ->orderByRaw('COALESCE(SUM(total), 0) DESC')
            ->orderBy('metodo_pago')
            ->get()
            ->map(fn (object $fila): array => [
                'metodo_pago' => (string) $fila->metodo_pago,
                'cantidad_ventas' => (int) $fila->cantidad_ventas,
                'monto_total' => $this->formatearDecimal($fila->monto_total),
            ])
            ->values()
            ->all();

        $porCategoria = $this->aplicarRangoFechas(
            DB::table('detalle_ventas')
                ->join('ventas', 'ventas.id', '=', 'detalle_ventas.venta_id')
                ->join('libros', 'libros.id', '=', 'detalle_ventas.libro_id'),
            'ventas.fecha',
            $desde,
            $hasta
        )
            ->selectRaw('libros.categoria, COALESCE(SUM(detalle_ventas.cantidad), 0) as unidades_vendidas, ROUND(COALESCE(SUM(detalle_ventas.subtotal), 0), 2) as monto_total')
            ->groupBy('libros.categoria')
            ->orderByRaw('COALESCE(SUM(detalle_ventas.subtotal), 0) DESC')
            ->orderBy('libros.categoria')
            ->get()
            ->map(fn (object $fila): array => [
                'categoria' => (string) $fila->categoria,
                'unidades_vendidas' => (int) $fila->unidades_vendidas,
                'monto_total' => $this->formatearDecimal($fila->monto_total),
            ])
            ->values()
            ->all();

        $topLibros = $this->aplicarRangoFechas(
            DB::table('detalle_ventas')
                ->join('ventas', 'ventas.id', '=', 'detalle_ventas.venta_id')
                ->join('libros', 'libros.id', '=', 'detalle_ventas.libro_id'),
            'ventas.fecha',
            $desde,
            $hasta
        )
            ->selectRaw('libros.id as libro_id, libros.isbn, libros.titulo, libros.autor, libros.categoria, COALESCE(SUM(detalle_ventas.cantidad), 0) as unidades_vendidas, ROUND(COALESCE(SUM(detalle_ventas.subtotal), 0), 2) as monto_total')
            ->groupBy('libros.id', 'libros.isbn', 'libros.titulo', 'libros.autor', 'libros.categoria')
            ->orderByRaw('COALESCE(SUM(detalle_ventas.cantidad), 0) DESC')
            ->orderByRaw('COALESCE(SUM(detalle_ventas.subtotal), 0) DESC')
            ->orderBy('libros.id')
            ->limit(10)
            ->get()
            ->map(fn (object $fila): array => [
                'libro_id' => (int) $fila->libro_id,
                'isbn' => (string) $fila->isbn,
                'titulo' => (string) $fila->titulo,
                'autor' => (string) $fila->autor,
                'categoria' => (string) $fila->categoria,
                'unidades_vendidas' => (int) $fila->unidades_vendidas,
                'monto_total' => $this->formatearDecimal($fila->monto_total),
            ])
            ->values()
            ->all();

        $porDia = $this->aplicarRangoFechas(DB::table('ventas'), 'ventas.fecha', $desde, $hasta)
            ->selectRaw('DATE(ventas.fecha) as dia, COUNT(*) as cantidad_ventas, ROUND(COALESCE(SUM(ventas.total), 0), 2) as monto_total')
            ->groupByRaw('DATE(ventas.fecha)')
            ->orderByRaw('DATE(ventas.fecha) ASC')
            ->get()
            ->map(fn (object $fila): array => [
                'dia' => (string) $fila->dia,
                'cantidad_ventas' => (int) $fila->cantidad_ventas,
                'monto_total' => $this->formatearDecimal($fila->monto_total),
            ])
            ->values()
            ->all();

        return [
            'filtros' => [
                'desde' => $desde?->toDateString(),
                'hasta' => $hasta?->toDateString(),
            ],
            'resumen' => [
                'total_ventas' => $totalVentas,
                'monto_total' => $montoTotal,
                'unidades_vendidas' => $unidadesVendidas,
                'ticket_promedio' => $ticketPromedio,
            ],
            'por_metodo_pago' => $porMetodoPago,
            'por_categoria' => $porCategoria,
            'top_libros' => $topLibros,
            'por_dia' => $porDia,
        ];
    }

    /**
     * Genera el reporte de valorización de inventario y alertas de bajo stock de venta.
     *
     * @return array<string, mixed>
     */
    public function inventario(int $umbralBajoStock = 5): array
    {
        $umbral = max(0, $umbralBajoStock);

        $totales = DB::table('libros')
            ->selectRaw('COUNT(*) as total_titulos, COALESCE(SUM(stock_venta), 0) as total_unidades_venta, COALESCE(SUM(stock_sala), 0) as total_unidades_sala, ROUND(COALESCE(SUM(precio_venta * stock_venta), 0), 2) as valor_inventario_venta')
            ->first();

        $librosBajoStockCount = Libro::query()
            ->where('stock_venta', '<=', $umbral)
            ->count();

        $librosSinStockVentaCount = Libro::query()
            ->where('stock_venta', '=', 0)
            ->count();

        $porCategoria = DB::table('libros')
            ->selectRaw('categoria, COUNT(*) as titulos, COALESCE(SUM(stock_venta), 0) as unidades_venta, COALESCE(SUM(stock_sala), 0) as unidades_sala, ROUND(COALESCE(SUM(precio_venta * stock_venta), 0), 2) as valor_inventario_venta')
            ->groupBy('categoria')
            ->orderBy('categoria')
            ->get()
            ->map(fn (object $fila): array => [
                'categoria' => (string) $fila->categoria,
                'titulos' => (int) $fila->titulos,
                'unidades_venta' => (int) $fila->unidades_venta,
                'unidades_sala' => (int) $fila->unidades_sala,
                'valor_inventario_venta' => $this->formatearDecimal($fila->valor_inventario_venta),
            ])
            ->values()
            ->all();

        $alertasBajoStock = Libro::query()
            ->where('stock_venta', '<=', $umbral)
            ->orderBy('stock_venta')
            ->orderBy('titulo')
            ->get(['id', 'isbn', 'titulo', 'autor', 'categoria', 'precio_venta', 'stock_venta', 'stock_sala'])
            ->map(fn (Libro $libro): array => [
                'id' => $libro->id,
                'isbn' => $libro->isbn,
                'titulo' => $libro->titulo,
                'autor' => $libro->autor,
                'categoria' => $libro->categoria,
                'precio_venta' => (string) $libro->precio_venta,
                'stock_venta' => $libro->stock_venta,
                'stock_sala' => $libro->stock_sala,
            ])
            ->values()
            ->all();

        return [
            'umbral_bajo_stock' => $umbral,
            'resumen' => [
                'total_titulos' => (int) ($totales->total_titulos ?? 0),
                'total_unidades_venta' => (int) ($totales->total_unidades_venta ?? 0),
                'total_unidades_sala' => (int) ($totales->total_unidades_sala ?? 0),
                'valor_inventario_venta' => $this->formatearDecimal($totales->valor_inventario_venta ?? '0'),
                'libros_bajo_stock_count' => $librosBajoStockCount,
                'libros_sin_stock_venta_count' => $librosSinStockVentaCount,
            ],
            'por_categoria' => $porCategoria,
            'alertas_bajo_stock' => $alertasBajoStock,
        ];
    }

    /**
     * Genera el reporte histórico de cajas abiertas/cerradas y desglose de movimientos.
     *
     * @param  array{desde?: string|null, hasta?: string|null}  $filtros
     * @return array<string, mixed>
     */
    public function caja(array $filtros = []): array
    {
        [$desde, $hasta] = $this->parsearRangoFechas($filtros);

        $totalesCajas = $this->aplicarRangoFechas(DB::table('cajas'), 'cajas.fecha_apertura', $desde, $hasta)
            ->selectRaw('COUNT(*) as total_cajas, ROUND(COALESCE(SUM(monto_inicial), 0), 2) as total_monto_inicial')
            ->first();

        $cajasAbiertas = Caja::query()
            ->when($desde !== null, fn ($q) => $q->where('fecha_apertura', '>=', $desde))
            ->when($hasta !== null, fn ($q) => $q->where('fecha_apertura', '<=', $hasta))
            ->where('abierta', true)
            ->count();

        $totalesCerradas = Caja::query()
            ->when($desde !== null, fn ($q) => $q->where('fecha_apertura', '>=', $desde))
            ->when($hasta !== null, fn ($q) => $q->where('fecha_apertura', '<=', $hasta))
            ->where('abierta', false)
            ->selectRaw('COUNT(*) as cajas_cerradas, ROUND(COALESCE(SUM(monto_esperado), 0), 2) as total_monto_esperado, ROUND(COALESCE(SUM(monto_final_declarado), 0), 2) as total_monto_final_declarado')
            ->first();

        $totalEsperado = $this->formatearDecimal($totalesCerradas->total_monto_esperado ?? '0');
        $totalFinalDeclarado = $this->formatearDecimal($totalesCerradas->total_monto_final_declarado ?? '0');
        $diferenciaAcumulada = bcsub($totalFinalDeclarado, $totalEsperado, 2);

        $porMetodoPago = $this->aplicarRangoFechas(
            DB::table('movimientos_caja')->join('cajas', 'cajas.id', '=', 'movimientos_caja.caja_id'),
            'cajas.fecha_apertura',
            $desde,
            $hasta
        )
            ->selectRaw("movimientos_caja.metodo_pago, ROUND(COALESCE(SUM(CASE WHEN movimientos_caja.tipo_movimiento = 'ingreso' THEN movimientos_caja.monto ELSE 0 END), 0), 2) as ingresos, ROUND(COALESCE(SUM(CASE WHEN movimientos_caja.tipo_movimiento = 'egreso' THEN movimientos_caja.monto ELSE 0 END), 0), 2) as egresos")
            ->groupBy('movimientos_caja.metodo_pago')
            ->orderBy('movimientos_caja.metodo_pago')
            ->get()
            ->map(function (object $fila): array {
                $ingresos = $this->formatearDecimal($fila->ingresos);
                $egresos = $this->formatearDecimal($fila->egresos);

                return [
                    'metodo_pago' => (string) $fila->metodo_pago,
                    'ingresos' => $ingresos,
                    'egresos' => $egresos,
                    'neto' => bcsub($ingresos, $egresos, 2),
                ];
            })
            ->values()
            ->all();

        $porOrigen = $this->aplicarRangoFechas(
            DB::table('movimientos_caja')->join('cajas', 'cajas.id', '=', 'movimientos_caja.caja_id'),
            'cajas.fecha_apertura',
            $desde,
            $hasta
        )
            ->selectRaw("movimientos_caja.origen_tipo, COUNT(*) as cantidad_movimientos, ROUND(COALESCE(SUM(CASE WHEN movimientos_caja.tipo_movimiento = 'ingreso' THEN movimientos_caja.monto ELSE 0 END), 0), 2) as ingresos, ROUND(COALESCE(SUM(CASE WHEN movimientos_caja.tipo_movimiento = 'egreso' THEN movimientos_caja.monto ELSE 0 END), 0), 2) as egresos")
            ->groupBy('movimientos_caja.origen_tipo')
            ->orderBy('movimientos_caja.origen_tipo')
            ->get()
            ->map(fn (object $fila): array => [
                'origen_tipo' => (string) $fila->origen_tipo,
                'cantidad_movimientos' => (int) $fila->cantidad_movimientos,
                'ingresos' => $this->formatearDecimal($fila->ingresos),
                'egresos' => $this->formatearDecimal($fila->egresos),
            ])
            ->values()
            ->all();

        $cajas = Caja::query()
            ->with('empleado:id,nombre,email')
            ->when($desde !== null, fn ($q) => $q->where('fecha_apertura', '>=', $desde))
            ->when($hasta !== null, fn ($q) => $q->where('fecha_apertura', '<=', $hasta))
            ->orderByDesc('fecha_apertura')
            ->orderByDesc('id')
            ->get()
            ->map(function (Caja $caja): array {
                $diferencia = (! $caja->abierta && $caja->monto_esperado !== null && $caja->monto_final_declarado !== null)
                    ? bcsub((string) $caja->monto_final_declarado, (string) $caja->monto_esperado, 2)
                    : null;

                return [
                    'id' => $caja->id,
                    'empleado_id' => $caja->empleado_id,
                    'empleado' => $caja->empleado,
                    'fecha_apertura' => $caja->fecha_apertura?->toIso8601String(),
                    'fecha_cierre' => $caja->fecha_cierre?->toIso8601String(),
                    'monto_inicial' => (string) $caja->monto_inicial,
                    'monto_esperado' => $caja->monto_esperado !== null ? (string) $caja->monto_esperado : null,
                    'monto_final_declarado' => $caja->monto_final_declarado !== null ? (string) $caja->monto_final_declarado : null,
                    'diferencia' => $diferencia,
                    'abierta' => $caja->abierta,
                    'fuera_de_turno' => (bool) $caja->fuera_de_turno,
                    'observacion_apertura' => $caja->observacion_apertura,
                ];
            })
            ->values()
            ->all();

        return [
            'filtros' => [
                'desde' => $desde?->toDateString(),
                'hasta' => $hasta?->toDateString(),
            ],
            'resumen' => [
                'total_cajas' => (int) ($totalesCajas->total_cajas ?? 0),
                'cajas_abiertas' => $cajasAbiertas,
                'cajas_cerradas' => (int) ($totalesCerradas->cajas_cerradas ?? 0),
                'total_monto_inicial' => $this->formatearDecimal($totalesCajas->total_monto_inicial ?? '0'),
                'total_monto_esperado' => $totalEsperado,
                'total_monto_final_declarado' => $totalFinalDeclarado,
                'diferencia_acumulada' => $diferenciaAcumulada,
            ],
            'por_metodo_pago' => $porMetodoPago,
            'por_origen' => $porOrigen,
            'cajas' => $cajas,
        ];
    }

    /**
     * @param  array{desde?: string|null, hasta?: string|null}  $filtros
     * @return array{0: CarbonImmutable|null, 1: CarbonImmutable|null}
     */
    private function parsearRangoFechas(array $filtros): array
    {
        $desde = ! empty($filtros['desde'])
            ? CarbonImmutable::parse((string) $filtros['desde'])->startOfDay()
            : null;

        $hasta = ! empty($filtros['hasta'])
            ? CarbonImmutable::parse((string) $filtros['hasta'])->endOfDay()
            : null;

        return [$desde, $hasta];
    }

    private function aplicarRangoFechas(
        Builder $query,
        string $columna,
        ?CarbonImmutable $desde,
        ?CarbonImmutable $hasta
    ): Builder {
        if ($desde !== null) {
            $query->where($columna, '>=', $desde);
        }

        if ($hasta !== null) {
            $query->where($columna, '<=', $hasta);
        }

        return $query;
    }

    private function formatearDecimal(mixed $valor): string
    {
        $texto = trim((string) ($valor ?? '0'));

        if ($texto === '' || ! is_numeric($texto) || in_array($texto, ['-0', '-0.0', '-0.00'], true)) {
            return '0.00';
        }

        return bcadd($texto, '0', 2);
    }
}
