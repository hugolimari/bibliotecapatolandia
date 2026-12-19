<?php

namespace Tests\Feature;

use App\Models\Libro;
use App\Models\MovimientoCaja;
use App\Models\User;
use App\Models\Venta;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class VentaPosTest extends TestCase
{
    use RefreshDatabase;

    public function test_invitado_no_puede_acceder_a_ventas(): void
    {
        $this->getJson('/api/ventas')->assertUnauthorized();
        $this->postJson('/api/ventas', [])->assertUnauthorized();

        $invitado = User::factory()->create();
        Sanctum::actingAs($invitado);

        $this->getJson('/api/ventas')->assertForbidden();
        $this->postJson('/api/ventas', [])->assertForbidden();
    }

    public function test_no_permite_registrar_venta_sin_caja_abierta(): void
    {
        $cajero = User::factory()->cajero()->create();
        $libro = Libro::create([
            'isbn' => '978-0132350884',
            'titulo' => 'Código Limpio',
            'autor' => 'Robert C. Martin',
            'categoria' => 'Programación',
            'precio_venta' => '120.00',
            'stock_venta' => 5,
            'stock_sala' => 2,
        ]);

        Sanctum::actingAs($cajero);

        $this->postJson('/api/ventas', [
            'metodo_pago' => 'efectivo',
            'items' => [
                ['libro_id' => $libro->id, 'cantidad' => 1],
            ],
        ])->assertUnprocessable()
            ->assertJsonPath('message', 'Debes tener una caja abierta para registrar ventas.');

        $this->assertDatabaseCount('ventas', 0);
        $this->assertSame(5, $libro->fresh()->stock_venta);
    }

    public function test_venta_pos_exitosa_descuenta_solo_stock_venta_y_registra_movimiento_caja(): void
    {
        $cajero = User::factory()->cajero()->create();
        $cliente = User::factory()->create();

        $libro1 = Libro::create([
            'isbn' => '978-0135957059',
            'titulo' => 'El Programador Pragmático',
            'autor' => 'David Thomas',
            'categoria' => 'Programación',
            'precio_venta' => '150.50',
            'stock_venta' => 8,
            'stock_sala' => 3,
        ]);

        $libro2 = Libro::create([
            'isbn' => '978-8499890944',
            'titulo' => '1984',
            'autor' => 'George Orwell',
            'categoria' => 'Literatura',
            'precio_venta' => '75.25',
            'stock_venta' => 4,
            'stock_sala' => 5,
        ]);

        Sanctum::actingAs($cajero);

        $cajaId = $this->postJson('/api/cajas/abrir', [
            'monto_inicial' => 100,
            'observacion_apertura' => 'Apertura de prueba',
        ])->json('id');

        // Enviar precios falsos o totales desde el cliente no debe afectar el cálculo en servidor
        $respuesta = $this->postJson('/api/ventas', [
            'cliente_id' => $cliente->id,
            'metodo_pago' => 'tarjeta',
            'total' => 1.00,
            'items' => [
                ['libro_id' => $libro2->id, 'cantidad' => 2, 'precio_unitario' => 1.00],
                ['libro_id' => $libro1->id, 'cantidad' => 1, 'precio_unitario' => 1.00],
            ],
        ]);

        // Total esperado: (75.25 * 2) + (150.50 * 1) = 150.50 + 150.50 = 301.00
        $respuesta->assertCreated()
            ->assertJsonPath('caja_id', $cajaId)
            ->assertJsonPath('cajero_id', $cajero->id)
            ->assertJsonPath('cliente_id', $cliente->id)
            ->assertJsonPath('total', '301.00')
            ->assertJsonPath('metodo_pago', 'tarjeta')
            ->assertJsonCount(2, 'detalles');

        $ventaId = $respuesta->json('id');

        // Verifica descuento exclusivo de stock_venta y preservación intacta de stock_sala
        $libro1->refresh();
        $libro2->refresh();
        $this->assertSame(7, $libro1->stock_venta);
        $this->assertSame(3, $libro1->stock_sala);
        $this->assertSame(2, $libro2->stock_venta);
        $this->assertSame(5, $libro2->stock_sala);

        // Verifica MovimientoCaja con metodo_pago correcto
        $movimiento = MovimientoCaja::query()
            ->where('origen_tipo', 'venta')
            ->where('origen_id', $ventaId)
            ->first();

        $this->assertNotNull($movimiento);
        $this->assertSame($cajaId, $movimiento->caja_id);
        $this->assertSame('ingreso', $movimiento->tipo_movimiento);
        $this->assertSame('301.00', $movimiento->monto);
        $this->assertSame('tarjeta', $movimiento->metodo_pago);

        // Registra segunda venta en efectivo y valida arqueo de cierre
        $this->postJson('/api/ventas', [
            'metodo_pago' => 'efectivo',
            'items' => [
                ['libro_id' => $libro2->id, 'cantidad' => 1],
            ],
        ])->assertCreated()
            ->assertJsonPath('total', '75.25');

        $this->postJson("/api/cajas/{$cajaId}/cerrar", [
            'monto_final_declarado' => 175.25,
        ])->assertOk()
            ->assertJsonPath('monto_esperado', '175.25')
            ->assertJsonPath('diferencia', '0.00')
            ->assertJsonPath('desglose_por_metodo.tarjeta.ingresos', '301.00')
            ->assertJsonPath('desglose_por_metodo.efectivo.ingresos', '75.25');
    }

    public function test_rollback_completo_cuando_stock_venta_es_insuficiente_aunque_haya_stock_sala(): void
    {
        $cajero = User::factory()->cajero()->create();

        $libroDisponible = Libro::create([
            'isbn' => '978-0132350884',
            'titulo' => 'Código Limpio',
            'autor' => 'Robert C. Martin',
            'categoria' => 'Programación',
            'precio_venta' => '100.00',
            'stock_venta' => 5,
            'stock_sala' => 2,
        ]);

        // Tiene stock_sala = 10 pero solo stock_venta = 1
        $libroSinStockVenta = Libro::create([
            'isbn' => '978-8437604947',
            'titulo' => 'Pedro Páramo',
            'autor' => 'Juan Rulfo',
            'categoria' => 'Literatura',
            'precio_venta' => '80.00',
            'stock_venta' => 1,
            'stock_sala' => 10,
        ]);

        Sanctum::actingAs($cajero);

        $this->postJson('/api/cajas/abrir', [
            'monto_inicial' => 50,
            'observacion_apertura' => 'Apertura de prueba',
        ])->assertCreated();

        $this->postJson('/api/ventas', [
            'metodo_pago' => 'efectivo',
            'items' => [
                ['libro_id' => $libroDisponible->id, 'cantidad' => 2],
                ['libro_id' => $libroSinStockVenta->id, 'cantidad' => 2],
            ],
        ])->assertUnprocessable();

        // Rollback completo: el primer libro tampoco debe haberse descontado
        $this->assertSame(5, $libroDisponible->fresh()->stock_venta);
        $this->assertSame(2, $libroDisponible->fresh()->stock_sala);
        $this->assertSame(1, $libroSinStockVenta->fresh()->stock_venta);
        $this->assertSame(10, $libroSinStockVenta->fresh()->stock_sala);

        $this->assertDatabaseCount('ventas', 0);
        $this->assertDatabaseCount('detalle_ventas', 0);
        $this->assertDatabaseCount('movimientos_caja', 0);
    }

    public function test_validaciones_de_payload_en_venta_pos(): void
    {
        $cajero = User::factory()->cajero()->create();
        $libro = Libro::create([
            'isbn' => '978-0132350884',
            'titulo' => 'Código Limpio',
            'autor' => 'Robert C. Martin',
            'categoria' => 'Programación',
            'precio_venta' => '100.00',
            'stock_venta' => 5,
            'stock_sala' => 1,
        ]);

        Sanctum::actingAs($cajero);

        $this->postJson('/api/ventas', [
            'metodo_pago' => 'cripto',
            'items' => [],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['metodo_pago', 'items']);

        $this->postJson('/api/ventas', [
            'metodo_pago' => 'efectivo',
            'items' => [
                ['libro_id' => $libro->id, 'cantidad' => 0],
                ['libro_id' => $libro->id, 'cantidad' => 1],
            ],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['items.0.cantidad', 'items.0.libro_id', 'items.1.libro_id']);
    }

    public function test_cajero_solo_ve_sus_propias_ventas_y_gerente_ve_todas_con_filtros(): void
    {
        $gerente = User::factory()->gerente()->create();
        $cajero1 = User::factory()->cajero()->create();
        $cajero2 = User::factory()->cajero()->create();

        $libro = Libro::create([
            'isbn' => '978-1449373320',
            'titulo' => 'Diseño de Aplicaciones Intensivas en Datos',
            'autor' => 'Martin Kleppmann',
            'categoria' => 'Programación',
            'precio_venta' => '200.00',
            'stock_venta' => 20,
            'stock_sala' => 2,
        ]);

        // Venta antigua de cajero1
        Sanctum::actingAs($cajero1);
        $this->postJson('/api/cajas/abrir', ['monto_inicial' => 100, 'observacion_apertura' => 'Apertura de prueba'])->assertCreated();

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-01 10:00:00'));
        $venta1Id = $this->postJson('/api/ventas', [
            'metodo_pago' => 'efectivo',
            'items' => [['libro_id' => $libro->id, 'cantidad' => 1]],
        ])->assertCreated()->json('id');

        // Venta reciente de cajero2
        Sanctum::actingAs($cajero2);
        $this->postJson('/api/cajas/abrir', ['monto_inicial' => 100, 'observacion_apertura' => 'Apertura de prueba'])->assertCreated();

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-08 15:30:00'));
        $venta2Id = $this->postJson('/api/ventas', [
            'metodo_pago' => 'qr',
            'items' => [['libro_id' => $libro->id, 'cantidad' => 2]],
        ])->assertCreated()->json('id');

        CarbonImmutable::setTestNow();

        // Cajero 1 solo ve su propia venta incluso si intenta filtrar por cajero2
        Sanctum::actingAs($cajero1);
        $this->getJson("/api/ventas?cajero_id={$cajero2->id}")
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $venta1Id)
            ->assertJsonPath('0.cajero_id', $cajero1->id);

        // Cajero 2 solo ve su propia venta
        Sanctum::actingAs($cajero2);
        $this->getJson('/api/ventas')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $venta2Id);

        // Gerente ve todas y puede filtrar por rango de fechas
        Sanctum::actingAs($gerente);
        $this->getJson('/api/ventas')
            ->assertOk()
            ->assertJsonCount(2);

        $this->getJson('/api/ventas?desde=2026-12-05&hasta=2026-12-08')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $venta2Id);

        $this->assertSame(2, Venta::count());
    }
}
