<?php

namespace Tests\Feature;

use App\Models\Caja;
use App\Models\DetalleVenta;
use App\Models\Libro;
use App\Models\MovimientoCaja;
use App\Models\User;
use App\Models\Venta;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ReporteTest extends TestCase
{
    use RefreshDatabase;

    public function test_solo_gerente_puede_acceder_a_los_reportes(): void
    {
        $this->getJson('/api/reportes/ventas')->assertUnauthorized();
        $this->getJson('/api/reportes/inventario')->assertUnauthorized();
        $this->getJson('/api/reportes/caja')->assertUnauthorized();

        foreach ([User::factory()->create(), User::factory()->cajero()->create()] as $usuario) {
            Sanctum::actingAs($usuario);

            $this->getJson('/api/reportes/ventas')->assertForbidden();
            $this->getJson('/api/reportes/inventario')->assertForbidden();
            $this->getJson('/api/reportes/caja')->assertForbidden();
        }
    }

    public function test_reporte_ventas_calcula_agregados_y_filtra_por_fechas(): void
    {
        $gerente = User::factory()->gerente()->create();
        $cajero = User::factory()->cajero()->create();

        $libroProg = Libro::create([
            'isbn' => '978-0132350884',
            'titulo' => 'Código Limpio',
            'autor' => 'Robert C. Martin',
            'categoria' => 'Programación',
            'precio_venta' => '100.00',
            'stock_venta' => 10,
            'stock_sala' => 2,
        ]);

        $libroLit = Libro::create([
            'isbn' => '978-8437604947',
            'titulo' => 'Pedro Páramo',
            'autor' => 'Juan Rulfo',
            'categoria' => 'Literatura',
            'precio_venta' => '50.00',
            'stock_venta' => 8,
            'stock_sala' => 3,
        ]);

        $caja = Caja::create([
            'empleado_id' => $cajero->id,
            'fecha_apertura' => CarbonImmutable::parse('2026-12-01 08:00:00'),
            'fecha_cierre' => CarbonImmutable::parse('2026-12-08 20:00:00'),
            'monto_inicial' => '100.00',
            'monto_esperado' => '250.00',
            'monto_final_declarado' => '250.00',
            'abierta' => false,
        ]);

        // Venta 1: fuera de rango filtrado
        $venta1 = Venta::create([
            'caja_id' => $caja->id,
            'cajero_id' => $cajero->id,
            'fecha' => CarbonImmutable::parse('2026-11-25 11:00:00'),
            'total' => '50.00',
            'metodo_pago' => 'efectivo',
        ]);
        DetalleVenta::create([
            'venta_id' => $venta1->id,
            'libro_id' => $libroLit->id,
            'cantidad' => 1,
            'precio_unitario' => '50.00',
            'subtotal' => '50.00',
        ]);

        // Venta 2: dentro de rango filtrado
        $venta2 = Venta::create([
            'caja_id' => $caja->id,
            'cajero_id' => $cajero->id,
            'fecha' => CarbonImmutable::parse('2026-12-05 14:30:00'),
            'total' => '250.00',
            'metodo_pago' => 'tarjeta',
        ]);
        DetalleVenta::create([
            'venta_id' => $venta2->id,
            'libro_id' => $libroProg->id,
            'cantidad' => 2,
            'precio_unitario' => '100.00',
            'subtotal' => '200.00',
        ]);
        DetalleVenta::create([
            'venta_id' => $venta2->id,
            'libro_id' => $libroLit->id,
            'cantidad' => 1,
            'precio_unitario' => '50.00',
            'subtotal' => '50.00',
        ]);

        // Venta 3: dentro de rango filtrado
        $venta3 = Venta::create([
            'caja_id' => $caja->id,
            'cajero_id' => $cajero->id,
            'fecha' => CarbonImmutable::parse('2026-12-06 10:00:00'),
            'total' => '100.00',
            'metodo_pago' => 'efectivo',
        ]);
        DetalleVenta::create([
            'venta_id' => $venta3->id,
            'libro_id' => $libroProg->id,
            'cantidad' => 1,
            'precio_unitario' => '100.00',
            'subtotal' => '100.00',
        ]);

        // El gerente no necesita caja abierta para consultar reportes
        Sanctum::actingAs($gerente);

        // Sin filtro de fechas: 3 ventas, monto 400.00, 5 unidades
        $this->getJson('/api/reportes/ventas')
            ->assertOk()
            ->assertJsonPath('resumen.total_ventas', 3)
            ->assertJsonPath('resumen.monto_total', '400.00')
            ->assertJsonPath('resumen.unidades_vendidas', 5)
            ->assertJsonPath('resumen.ticket_promedio', '133.33')
            ->assertJsonPath('top_libros.0.libro_id', $libroProg->id)
            ->assertJsonPath('top_libros.0.unidades_vendidas', 3);

        // Con rango 2026-12-01 a 2026-12-08: 2 ventas, monto 350.00, 4 unidades
        $this->getJson('/api/reportes/ventas?desde=2026-12-01&hasta=2026-12-08')
            ->assertOk()
            ->assertJsonPath('filtros.desde', '2026-12-01')
            ->assertJsonPath('filtros.hasta', '2026-12-08')
            ->assertJsonPath('resumen.total_ventas', 2)
            ->assertJsonPath('resumen.monto_total', '350.00')
            ->assertJsonPath('resumen.unidades_vendidas', 4)
            ->assertJsonPath('resumen.ticket_promedio', '175.00')
            ->assertJsonCount(2, 'por_metodo_pago')
            ->assertJsonCount(2, 'por_categoria')
            ->assertJsonCount(2, 'por_dia');
    }

    public function test_reporte_inventario_calcula_valorizacion_y_alertas_bajo_stock(): void
    {
        $gerente = User::factory()->gerente()->create();

        Libro::create([
            'isbn' => '978-0132350884',
            'titulo' => 'Código Limpio',
            'autor' => 'Robert C. Martin',
            'categoria' => 'Programación',
            'precio_venta' => '100.00',
            'stock_venta' => 0,
            'stock_sala' => 4,
        ]);

        Libro::create([
            'isbn' => '978-0135957059',
            'titulo' => 'El Programador Pragmático',
            'autor' => 'David Thomas',
            'categoria' => 'Programación',
            'precio_venta' => '120.50',
            'stock_venta' => 3,
            'stock_sala' => 2,
        ]);

        Libro::create([
            'isbn' => '978-8437604947',
            'titulo' => 'Pedro Páramo',
            'autor' => 'Juan Rulfo',
            'categoria' => 'Literatura',
            'precio_venta' => '60.00',
            'stock_venta' => 10,
            'stock_sala' => 5,
        ]);

        Sanctum::actingAs($gerente);

        // Valorización: (100 * 0) + (120.50 * 3) + (60.00 * 10) = 361.50 + 600.00 = 961.50
        $this->getJson('/api/reportes/inventario')
            ->assertOk()
            ->assertJsonPath('umbral_bajo_stock', 5)
            ->assertJsonPath('resumen.total_titulos', 3)
            ->assertJsonPath('resumen.total_unidades_venta', 13)
            ->assertJsonPath('resumen.total_unidades_sala', 11)
            ->assertJsonPath('resumen.valor_inventario_venta', '961.50')
            ->assertJsonPath('resumen.libros_bajo_stock_count', 2)
            ->assertJsonPath('resumen.libros_sin_stock_venta_count', 1)
            ->assertJsonCount(2, 'por_categoria')
            ->assertJsonCount(2, 'alertas_bajo_stock');

        $this->getJson('/api/reportes/inventario?umbral_bajo_stock=2')
            ->assertOk()
            ->assertJsonPath('resumen.libros_bajo_stock_count', 1)
            ->assertJsonCount(1, 'alertas_bajo_stock');
    }

    public function test_reporte_caja_resume_cajas_y_movimientos_por_metodo_y_origen(): void
    {
        $gerente = User::factory()->gerente()->create();
        $cajero = User::factory()->cajero()->create();

        $cajaCerrada = Caja::create([
            'empleado_id' => $cajero->id,
            'fecha_apertura' => CarbonImmutable::parse('2026-12-02 08:00:00'),
            'fecha_cierre' => CarbonImmutable::parse('2026-12-02 18:00:00'),
            'monto_inicial' => '100.00',
            'monto_esperado' => '180.00',
            'monto_final_declarado' => '175.00',
            'abierta' => false,
        ]);

        MovimientoCaja::create([
            'caja_id' => $cajaCerrada->id,
            'tipo_movimiento' => 'ingreso',
            'origen_tipo' => 'venta',
            'origen_id' => 1,
            'monto' => '100.00',
            'metodo_pago' => 'efectivo',
            'descripcion' => 'Venta #1',
            'created_at' => CarbonImmutable::parse('2026-12-02 10:00:00'),
        ]);

        MovimientoCaja::create([
            'caja_id' => $cajaCerrada->id,
            'tipo_movimiento' => 'egreso',
            'origen_tipo' => 'ajuste',
            'origen_id' => null,
            'monto' => '20.00',
            'metodo_pago' => 'efectivo',
            'descripcion' => 'Compra insumos',
            'created_at' => CarbonImmutable::parse('2026-12-02 12:00:00'),
        ]);

        MovimientoCaja::create([
            'caja_id' => $cajaCerrada->id,
            'tipo_movimiento' => 'ingreso',
            'origen_tipo' => 'pase_lectura',
            'origen_id' => 1,
            'monto' => '35.00',
            'metodo_pago' => 'qr',
            'descripcion' => 'Pase por día',
            'created_at' => CarbonImmutable::parse('2026-12-02 15:00:00'),
        ]);

        Caja::create([
            'empleado_id' => $gerente->id,
            'fecha_apertura' => CarbonImmutable::parse('2026-12-08 09:00:00'),
            'monto_inicial' => '50.00',
            'abierta' => true,
        ]);

        Sanctum::actingAs($gerente);

        $this->getJson('/api/reportes/caja?desde=2026-12-01&hasta=2026-12-08')
            ->assertOk()
            ->assertJsonPath('resumen.total_cajas', 2)
            ->assertJsonPath('resumen.cajas_abiertas', 1)
            ->assertJsonPath('resumen.cajas_cerradas', 1)
            ->assertJsonPath('resumen.total_monto_inicial', '150.00')
            ->assertJsonPath('resumen.total_monto_esperado', '180.00')
            ->assertJsonPath('resumen.total_monto_final_declarado', '175.00')
            ->assertJsonPath('resumen.diferencia_acumulada', '-5.00')
            ->assertJsonCount(2, 'por_metodo_pago')
            ->assertJsonCount(3, 'por_origen')
            ->assertJsonCount(2, 'cajas');

        $this->getJson('/api/reportes/ventas?desde=2026-12-10&hasta=2026-12-01')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['hasta']);

        $this->getJson('/api/reportes/caja?desde=2026-12-10&hasta=2026-12-01')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['hasta']);
    }
}
