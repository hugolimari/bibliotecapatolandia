<?php

namespace Database\Seeders;

use App\Models\Libro;
use App\Models\PrediccionDemanda;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PrediccionesDemandaSeeder extends Seeder
{
    /**
     * Pobla predicciones históricas variadas hasta el mes actual para mostrar evolución temporal
     * en la vista de administración sin esperar una ejecución manual inicial.
     */
    public function run(): void
    {
        if (PrediccionDemanda::query()->exists()) {
            return;
        }

        $libros = Libro::query()->orderBy('id')->get();
        if ($libros->isEmpty()) {
            return;
        }

        mt_srand(20261216);

        $ahora = CarbonImmutable::now();

        // Agrupar ventas reales por libro y mes (compatible con PostgreSQL y SQLite)
        $ventasPorLibroMes = [];
        $filasVentas = DB::table('detalle_ventas')
            ->join('ventas', 'ventas.id', '=', 'detalle_ventas.venta_id')
            ->select('detalle_ventas.libro_id', 'ventas.fecha', 'detalle_ventas.cantidad')
            ->get();

        foreach ($filasVentas as $fila) {
            $mes = CarbonImmutable::parse((string) $fila->fecha)->format('Y-m');
            $libroId = (int) $fila->libro_id;
            $ventasPorLibroMes[$libroId][$mes] = ($ventasPorLibroMes[$libroId][$mes] ?? 0) + (int) $fila->cantidad;
        }

        // Últimos 4 meses hasta el mes actual (ej. hace 3 meses .. mes actual)
        $periodosConfig = [
            ['offset' => 3, 'base_generado' => $ahora->subMonthsNoOverflow(3)->startOfMonth()->subDays(2)->setTime(9, 15)],
            ['offset' => 2, 'base_generado' => $ahora->subMonthsNoOverflow(2)->startOfMonth()->subDays(1)->setTime(14, 30)],
            ['offset' => 1, 'base_generado' => $ahora->subMonthsNoOverflow(1)->startOfMonth()->setTime(10, 45)],
            ['offset' => 0, 'base_generado' => $ahora->startOfMonth()->addDays(min(6, max(0, $ahora->day - 2)))->setTime(11, 20)],
        ];

        $filasAInsertar = [];

        foreach ($periodosConfig as $idxPeriodo => $cfg) {
            $mesObjetivo = $ahora->subMonthsNoOverflow($cfg['offset']);
            $periodoStr = $mesObjetivo->format('Y-m');
            $baseGenerado = $cfg['base_generado'];
            if ($baseGenerado->greaterThan($ahora)) {
                $baseGenerado = $ahora->subHours(2);
            }

            foreach ($libros as $idxLibro => $libro) {
                // Promedio de los 3 meses previos al periodo objetivo para estimar demanda realista
                $sumaPrevios = 0;
                $mesesConDatos = 0;
                for ($m = 1; $m <= 3; $m++) {
                    $mesPrev = $mesObjetivo->subMonthsNoOverflow($m)->format('Y-m');
                    $qty = $ventasPorLibroMes[$libro->id][$mesPrev] ?? 0;
                    $sumaPrevios += $qty;
                    if ($qty > 0) {
                        $mesesConDatos++;
                    }
                }

                $promedio = $sumaPrevios / 3;
                $factorTendencia = 1.0 + ($idxPeriodo * 0.04) + (mt_rand(-8, 12) / 100);
                $demandaEstimada = max(1, (int) round(max(1.0, $promedio) * $factorTendencia));

                // Confianza realista entre 68.00% y 94.50% según soporte histórico
                $baseConfianza = 68.0 + ($mesesConDatos * 6.5) + ($idxPeriodo * 1.5) + (mt_rand(-25, 35) / 10.0);
                $confianzaVal = max(55.0, min(95.0, $baseConfianza));

                // Fechas variadas de generación sin superar el instante actual
                $minutosExtra = ($idxLibro % 7) * 23 + mt_rand(0, 40);
                $diasRecalculo = ($cfg['offset'] === 0 && $idxLibro % 4 === 0)
                    ? mt_rand(0, max(0, $ahora->day - $baseGenerado->day))
                    : 0;
                $generadoEn = $baseGenerado->addDays($diasRecalculo)->addMinutes($minutosExtra);
                if ($generadoEn->greaterThan($ahora)) {
                    $generadoEn = $ahora->subMinutes(mt_rand(5, 180));
                }

                $filasAInsertar[] = [
                    'libro_id' => $libro->id,
                    'periodo' => $periodoStr,
                    'demanda_estimada' => $demandaEstimada,
                    'confianza' => number_format($confianzaVal, 2, '.', ''),
                    'generado_en' => $generadoEn->toDateTimeString(),
                ];
            }
        }

        if ($filasAInsertar !== []) {
            DB::transaction(function () use ($filasAInsertar): void {
                PrediccionDemanda::upsert(
                    $filasAInsertar,
                    ['libro_id', 'periodo'],
                    ['demanda_estimada', 'confianza', 'generado_en']
                );
            });
        }
    }
}
