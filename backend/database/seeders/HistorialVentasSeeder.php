<?php

namespace Database\Seeders;

use App\Models\Caja;
use App\Models\DetalleVenta;
use App\Models\Libro;
use App\Models\MovimientoCaja;
use App\Models\User;
use App\Models\Venta;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class HistorialVentasSeeder extends Seeder
{
    /**
     * Genera 9 meses de historial sintético (~480 ventas) con cajas cerradas y movimientos consistentes.
     */
    public function run(): void
    {
        if (Venta::query()->exists()) {
            return;
        }

        $cajeros = User::query()->where('rol', 'cajero')->get();
        $clientes = User::query()->where('rol', 'invitado')->get();
        $libros = Libro::query()->orderBy('id')->get();

        if ($cajeros->isEmpty() || $libros->isEmpty()) {
            return;
        }

        mt_srand(20261207);

        $metodosPago = ['efectivo', 'efectivo', 'tarjeta', 'transferencia', 'qr'];

        // Pesos por categoría para simular patrones diferenciados para scikit-learn
        $pesoCategoria = [
            'Programación' => 1.35,
            'Literatura' => 1.25,
            'Ciencia y Tecnología' => 1.00,
            'Historia y Filosofía' => 0.85,
            'Negocios y Economía' => 1.10,
        ];

        // 9 meses de ventas: desde hace 8 meses hasta el mes actual (sin superar ayer)
        $inicio = CarbonImmutable::now()->subMonths(8)->startOfMonth();
        $ventasPorMesBase = [42, 46, 50, 54, 52, 58, 60, 64, 54]; // Total = 480 ventas

        DB::transaction(function () use ($cajeros, $clientes, $libros, $metodosPago, $pesoCategoria, $inicio, $ventasPorMesBase): void {
            // Construir pool ponderado de libros
            $poolLibros = [];
            foreach ($libros as $libro) {
                $peso = (int) round(($pesoCategoria[$libro->categoria] ?? 1.0) * 10);
                for ($i = 0; $i < $peso; $i++) {
                    $poolLibros[] = $libro;
                }
            }

            foreach ($ventasPorMesBase as $mesOffset => $cantidadVentasMes) {
                $mesActual = $inicio->addMonths($mesOffset);
                $finMes = $mesOffset === count($ventasPorMesBase) - 1
                    ? CarbonImmutable::now()->subDay()->endOfDay()
                    : $mesActual->endOfMonth();

                if ($finMes->lessThan($mesActual)) {
                    $finMes = $mesActual->endOfDay();
                }

                // Crear 2 cajas históricas cerradas por mes (una por cajero o repartidas)
                $cajasMes = [];
                $efectivoAcumuladoPorCaja = [];

                foreach ($cajeros as $idxCajero => $cajero) {
                    $apertura = $mesActual->addDays($idxCajero * 14)->setTime(8, 30);
                    if ($apertura->greaterThan($finMes)) {
                        $apertura = $mesActual->setTime(8, 30);
                    }
                    $cierre = $apertura->addDays(13)->setTime(20, 0);
                    if ($cierre->greaterThan($finMes)) {
                        $cierre = $finMes;
                    }

                    $montoInicialCentavos = 20000; // 200.00 Bs
                    $caja = Caja::create([
                        'empleado_id' => $cajero->id,
                        'fecha_apertura' => $apertura,
                        'fecha_cierre' => $cierre,
                        'monto_inicial' => '200.00',
                        'monto_esperado' => '200.00',
                        'monto_final_declarado' => '200.00',
                        'abierta' => false,
                    ]);

                    $cajasMes[] = $caja;
                    $efectivoAcumuladoPorCaja[$caja->id] = $montoInicialCentavos;
                }

                $diasDisponibles = max(1, (int) $mesActual->diffInDays($finMes) + 1);

                for ($v = 0; $v < $cantidadVentasMes; $v++) {
                    $caja = $cajasMes[$v % count($cajasMes)];
                    $diaOffset = mt_rand(0, $diasDisponibles - 1);
                    $hora = mt_rand(9, 19);
                    $minuto = mt_rand(0, 59);
                    $fechaVenta = $mesActual->addDays($diaOffset)->setTime($hora, $minuto);

                    if ($fechaVenta->greaterThan($finMes)) {
                        $fechaVenta = $finMes;
                    }

                    $metodoPago = $metodosPago[mt_rand(0, count($metodosPago) - 1)];
                    $clienteId = (! $clientes->isEmpty() && mt_rand(1, 100) <= 45)
                        ? $clientes[mt_rand(0, $clientes->count() - 1)]->id
                        : null;

                    $numItems = mt_rand(1, 3);
                    $itemsElegidos = [];
                    $usadosIds = [];
                    $totalCentavos = 0;

                    for ($itemIdx = 0; $itemIdx < $numItems; $itemIdx++) {
                        $libro = $poolLibros[mt_rand(0, count($poolLibros) - 1)];
                        if (isset($usadosIds[$libro->id])) {
                            continue;
                        }
                        $usadosIds[$libro->id] = true;

                        // Tendencia creciente leve en meses recientes
                        $cantidad = ($mesOffset >= 5 && mt_rand(1, 100) <= 35) ? 2 : 1;
                        $precioCentavos = (int) bcmul((string) $libro->precio_venta, '100', 0);
                        $subtotalCentavos = $precioCentavos * $cantidad;
                        $totalCentavos += $subtotalCentavos;

                        $itemsElegidos[] = [
                            'libro_id' => $libro->id,
                            'cantidad' => $cantidad,
                            'precio_unitario' => bcdiv((string) $precioCentavos, '100', 2),
                            'subtotal' => bcdiv((string) $subtotalCentavos, '100', 2),
                        ];
                    }

                    $totalStr = bcdiv((string) $totalCentavos, '100', 2);

                    $venta = Venta::create([
                        'caja_id' => $caja->id,
                        'cajero_id' => $caja->empleado_id,
                        'cliente_id' => $clienteId,
                        'fecha' => $fechaVenta,
                        'total' => $totalStr,
                        'metodo_pago' => $metodoPago,
                    ]);

                    foreach ($itemsElegidos as $item) {
                        DetalleVenta::create([
                            'venta_id' => $venta->id,
                            'libro_id' => $item['libro_id'],
                            'cantidad' => $item['cantidad'],
                            'precio_unitario' => $item['precio_unitario'],
                            'subtotal' => $item['subtotal'],
                        ]);
                    }

                    MovimientoCaja::create([
                        'caja_id' => $caja->id,
                        'tipo_movimiento' => 'ingreso',
                        'origen_tipo' => 'venta',
                        'origen_id' => $venta->id,
                        'monto' => $totalStr,
                        'metodo_pago' => $metodoPago,
                        'descripcion' => "Venta histórica #{$venta->id}",
                        'created_at' => $fechaVenta,
                    ]);

                    if ($metodoPago === 'efectivo') {
                        $efectivoAcumuladoPorCaja[$caja->id] += $totalCentavos;
                    }
                }

                // Actualizar arqueo final de las cajas históricas del mes
                foreach ($cajasMes as $caja) {
                    $esperadoStr = bcdiv((string) $efectivoAcumuladoPorCaja[$caja->id], '100', 2);
                    $caja->update([
                        'monto_esperado' => $esperadoStr,
                        'monto_final_declarado' => $esperadoStr,
                    ]);
                }
            }
        });
    }
}
