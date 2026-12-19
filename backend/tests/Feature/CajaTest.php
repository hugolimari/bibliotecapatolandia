<?php

namespace Tests\Feature;

use App\Models\MovimientoCaja;
use App\Models\Turno;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CajaTest extends TestCase
{
    use RefreshDatabase;

    public function test_invitado_no_puede_acceder_al_modulo_de_caja(): void
    {
        $this->getJson('/api/cajas/actual')->assertUnauthorized();

        $invitado = User::factory()->create();
        Sanctum::actingAs($invitado);

        $this->getJson('/api/cajas/actual')->assertForbidden();
        $this->postJson('/api/cajas/abrir', ['monto_inicial' => 100])->assertForbidden();
    }

    public function test_empleado_no_puede_abrir_dos_cajas_simultaneas_pero_si_tras_cerrar(): void
    {
        $cajero1 = User::factory()->cajero()->create();
        $cajero2 = User::factory()->cajero()->create();

        Sanctum::actingAs($cajero1);

        // Sin caja abierta devuelve null
        $actual = $this->getJson('/api/cajas/actual')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/json');
        $this->assertSame('null', $actual->getContent());

        // Rechaza monto_inicial negativo
        $this->postJson('/api/cajas/abrir', [
            'monto_inicial' => -50,
        ])->assertUnprocessable();

        // Apertura válida (con motivo al no tener turno asignado)
        $apertura = $this->postJson('/api/cajas/abrir', [
            'monto_inicial' => 200,
            'observacion_apertura' => 'Reemplazo de compañero',
        ]);

        $apertura->assertCreated()
            ->assertJsonPath('empleado_id', $cajero1->id)
            ->assertJsonPath('monto_inicial', '200.00')
            ->assertJsonPath('abierta', true);

        $caja1Id = $apertura->json('id');

        $this->getJson('/api/cajas/actual')
            ->assertOk()
            ->assertJsonPath('id', $caja1Id)
            ->assertJsonPath('abierta', true);

        // Bloquea segunda caja abierta del mismo empleado
        $this->postJson('/api/cajas/abrir', [
            'monto_inicial' => 100,
            'observacion_apertura' => 'Reemplazo de compañero',
        ])->assertUnprocessable();

        // Otro empleado sí puede abrir su propia caja simultáneamente
        Sanctum::actingAs($cajero2);
        $this->postJson('/api/cajas/abrir', [
            'monto_inicial' => 150,
            'observacion_apertura' => 'Cambio de turno',
        ])->assertCreated()
            ->assertJsonPath('empleado_id', $cajero2->id);

        // Cierra caja1 y luego cajero1 puede abrir una nueva caja
        Sanctum::actingAs($cajero1);
        $this->postJson("/api/cajas/{$caja1Id}/cerrar", [
            'monto_final_declarado' => 200,
        ])->assertOk();

        $actualTrasCierre = $this->getJson('/api/cajas/actual')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/json');
        $this->assertSame('null', $actualTrasCierre->getContent());

        $this->postJson('/api/cajas/abrir', [
            'monto_inicial' => 300,
            'observacion_apertura' => 'Reapertura de prueba',
        ])->assertCreated()
            ->assertJsonPath('monto_inicial', '300.00');
    }

    public function test_movimientos_manuales_y_aislamiento_entre_cajeros(): void
    {
        $cajero1 = User::factory()->cajero()->create();
        $cajero2 = User::factory()->cajero()->create();

        Sanctum::actingAs($cajero1);
        $cajaId = $this->postJson('/api/cajas/abrir', [
            'monto_inicial' => 100,
            'observacion_apertura' => 'Apertura de prueba',
        ])->json('id');

        // Cajero 2 no puede consultar ni registrar movimientos en caja de cajero 1
        Sanctum::actingAs($cajero2);
        $this->getJson("/api/cajas/{$cajaId}/movimientos")->assertForbidden();
        $this->postJson("/api/cajas/{$cajaId}/movimientos", [
            'tipo_movimiento' => 'egreso',
            'monto' => 10,
            'descripcion' => 'Intento ajeno',
        ])->assertForbidden();
        $this->postJson("/api/cajas/{$cajaId}/cerrar", [
            'monto_final_declarado' => 100,
        ])->assertForbidden();

        // Cajero 1 registra egreso y ajuste válidos
        Sanctum::actingAs($cajero1);

        $this->postJson("/api/cajas/{$cajaId}/movimientos", [
            'tipo_movimiento' => 'invalido',
            'monto' => 0,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['tipo_movimiento', 'monto']);

        $this->postJson("/api/cajas/{$cajaId}/movimientos", [
            'tipo_movimiento' => 'egreso',
            'monto' => 25.50,
            'descripcion' => 'Compra de insumos de limpieza',
        ])->assertCreated()
            ->assertJsonPath('tipo_movimiento', 'egreso')
            ->assertJsonPath('origen_tipo', 'ajuste')
            ->assertJsonPath('metodo_pago', 'efectivo')
            ->assertJsonPath('monto', '25.50');

        $this->postJson("/api/cajas/{$cajaId}/movimientos", [
            'tipo_movimiento' => 'ajuste',
            'monto' => 40,
            'metodo_pago' => 'efectivo',
            'descripcion' => 'Reposición de sencillo',
        ])->assertCreated()
            ->assertJsonPath('tipo_movimiento', 'ingreso')
            ->assertJsonPath('origen_tipo', 'ajuste')
            ->assertJsonPath('monto', '40.00');

        $this->getJson("/api/cajas/{$cajaId}/movimientos")
            ->assertOk()
            ->assertJsonCount(2);

        // Cierra caja y rechaza nuevos movimientos
        $this->postJson("/api/cajas/{$cajaId}/cerrar", [
            'monto_final_declarado' => 114.50,
        ])->assertOk()
            ->assertJsonPath('monto_esperado', '114.50')
            ->assertJsonPath('diferencia', '0.00');

        $this->postJson("/api/cajas/{$cajaId}/movimientos", [
            'tipo_movimiento' => 'egreso',
            'monto' => 10,
            'descripcion' => 'Tardío',
        ])->assertUnprocessable();
    }

    public function test_cierre_calcula_arqueo_solo_sobre_efectivo_y_desglosa_por_metodo_pago(): void
    {
        $gerente = User::factory()->gerente()->create();
        Sanctum::actingAs($gerente);

        $cajaId = $this->postJson('/api/cajas/abrir', [
            'monto_inicial' => 200,
        ])->json('id');

        // Ingreso de venta en efectivo (+150.00)
        MovimientoCaja::create([
            'caja_id' => $cajaId,
            'tipo_movimiento' => 'ingreso',
            'origen_tipo' => 'venta',
            'origen_id' => 1,
            'monto' => '150.00',
            'metodo_pago' => 'efectivo',
            'descripcion' => 'Venta #1',
            'created_at' => CarbonImmutable::now(),
        ]);

        // Ingreso de venta con tarjeta (+300.00 -> NO debe afectar monto_esperado en efectivo)
        MovimientoCaja::create([
            'caja_id' => $cajaId,
            'tipo_movimiento' => 'ingreso',
            'origen_tipo' => 'venta',
            'origen_id' => 2,
            'monto' => '300.00',
            'metodo_pago' => 'tarjeta',
            'descripcion' => 'Venta #2',
            'created_at' => CarbonImmutable::now(),
        ]);

        // Ingreso de pase de lectura por QR (+35.00 -> NO debe afectar monto_esperado en efectivo)
        MovimientoCaja::create([
            'caja_id' => $cajaId,
            'tipo_movimiento' => 'ingreso',
            'origen_tipo' => 'pase_lectura',
            'origen_id' => 1,
            'monto' => '35.00',
            'metodo_pago' => 'qr',
            'descripcion' => 'Pase por día',
            'created_at' => CarbonImmutable::now(),
        ]);

        // Ajuste positivo en efectivo (+25.00) y egreso en efectivo (-40.00)
        $this->postJson("/api/cajas/{$cajaId}/movimientos", [
            'tipo_movimiento' => 'ajuste',
            'monto' => 25,
            'metodo_pago' => 'efectivo',
            'descripcion' => 'Ingreso de cambio',
        ])->assertCreated();

        $this->postJson("/api/cajas/{$cajaId}/movimientos", [
            'tipo_movimiento' => 'egreso',
            'monto' => 40,
            'metodo_pago' => 'efectivo',
            'descripcion' => 'Pago mensajería',
        ])->assertCreated();

        // Egreso con tarjeta (-15.00 -> para verificar desglose por método sin alterar efectivo)
        $this->postJson("/api/cajas/{$cajaId}/movimientos", [
            'tipo_movimiento' => 'egreso',
            'monto' => 15,
            'metodo_pago' => 'tarjeta',
            'descripcion' => 'Reversión parcial POS',
        ])->assertCreated();

        // Efectivo esperado = 200.00 + (150.00 + 25.00) - 40.00 = 335.00
        // Declarado = 330.00 => Diferencia = -5.00
        $cierre = $this->postJson("/api/cajas/{$cajaId}/cerrar", [
            'monto_final_declarado' => 330,
        ]);

        $cierre->assertOk()
            ->assertJsonPath('monto_inicial', '200.00')
            ->assertJsonPath('ingresos_efectivo', '175.00')
            ->assertJsonPath('egresos_efectivo', '40.00')
            ->assertJsonPath('monto_esperado', '335.00')
            ->assertJsonPath('monto_final_declarado', '330.00')
            ->assertJsonPath('diferencia', '-5.00')
            ->assertJsonPath('caja.abierta', false)
            ->assertJsonPath('desglose_por_metodo.efectivo.ingresos', '175.00')
            ->assertJsonPath('desglose_por_metodo.efectivo.egresos', '40.00')
            ->assertJsonPath('desglose_por_metodo.efectivo.neto', '135.00')
            ->assertJsonPath('desglose_por_metodo.tarjeta.ingresos', '300.00')
            ->assertJsonPath('desglose_por_metodo.tarjeta.egresos', '15.00')
            ->assertJsonPath('desglose_por_metodo.tarjeta.neto', '285.00')
            ->assertJsonPath('desglose_por_metodo.qr.ingresos', '35.00')
            ->assertJsonPath('desglose_por_metodo.qr.egresos', '0.00')
            ->assertJsonPath('desglose_por_metodo.qr.neto', '35.00');

        // No permite volver a cerrar una caja ya cerrada
        $this->postJson("/api/cajas/{$cajaId}/cerrar", [
            'monto_final_declarado' => 330,
        ])->assertUnprocessable();
    }

    public function test_cajero_requiere_motivo_fuera_de_turno_con_tolerancia_y_gerente_no(): void
    {
        try {
            $gerente = User::factory()->gerente()->create();
            $cajero = User::factory()->cajero()->create();

            Turno::create([
                'empleado_id' => $cajero->id,
                'fecha' => '2026-12-17',
                'hora_inicio' => '10:00:00',
                'hora_fin' => '14:00:00',
            ]);

            // Gerente sin turno puede abrir libremente sin motivo
            CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-17 08:00:00'));
            Sanctum::actingAs($gerente);
            $this->postJson('/api/cajas/abrir', ['monto_inicial' => 100])
                ->assertCreated()
                ->assertJsonPath('fuera_de_turno', false)
                ->assertJsonPath('observacion_apertura', null);

            // Cajero 16 min antes del turno (09:44): exige motivo (mínimo 5 caracteres)
            CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-17 09:44:00'));
            Sanctum::actingAs($cajero);
            $this->postJson('/api/cajas/abrir', ['monto_inicial' => 100])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['observacion_apertura']);

            $this->postJson('/api/cajas/abrir', [
                'monto_inicial' => 100,
                'observacion_apertura' => 'hola',
            ])->assertUnprocessable()
                ->assertJsonValidationErrors(['observacion_apertura']);

            // Con motivo válido sí abre y queda marcado fuera_de_turno
            $cajaFuera = $this->postJson('/api/cajas/abrir', [
                'monto_inicial' => 100,
                'observacion_apertura' => '  Reemplazo por ausencia  ',
            ])->assertCreated()
                ->assertJsonPath('fuera_de_turno', true)
                ->assertJsonPath('observacion_apertura', 'Reemplazo por ausencia');

            $cajaFueraId = $cajaFuera->json('id');

            // Aparece en el reporte de caja para gerencia
            Sanctum::actingAs($gerente);
            $reporte = $this->getJson('/api/reportes/caja')->assertOk()->json('cajas');
            $filaFuera = collect($reporte)->firstWhere('id', $cajaFueraId);
            $this->assertNotNull($filaFuera);
            $this->assertTrue($filaFuera['fuera_de_turno']);
            $this->assertSame('Reemplazo por ausencia', $filaFuera['observacion_apertura']);

            // Cierra para probar tolerancia
            Sanctum::actingAs($cajero);
            $this->postJson("/api/cajas/{$cajaFueraId}/cerrar", ['monto_final_declarado' => 100])->assertOk();

            // 15 min antes (09:45): dentro de tolerancia, no exige motivo
            CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-17 09:45:00'));
            $cajaTolInicio = $this->postJson('/api/cajas/abrir', ['monto_inicial' => 50])
                ->assertCreated()
                ->assertJsonPath('fuera_de_turno', false)
                ->assertJsonPath('observacion_apertura', null)
                ->json('id');
            $this->postJson("/api/cajas/{$cajaTolInicio}/cerrar", ['monto_final_declarado' => 50])->assertOk();

            // 15 min después (14:15): dentro de tolerancia, no exige motivo
            CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-17 14:15:00'));
            $cajaTolFin = $this->postJson('/api/cajas/abrir', ['monto_inicial' => 50])
                ->assertCreated()
                ->assertJsonPath('fuera_de_turno', false)
                ->json('id');
            $this->postJson("/api/cajas/{$cajaTolFin}/cerrar", ['monto_final_declarado' => 50])->assertOk();

            // 16 min después (14:16): fuera de turno nuevamente
            CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-17 14:16:00'));
            $this->postJson('/api/cajas/abrir', ['monto_inicial' => 50])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['observacion_apertura']);
        } finally {
            CarbonImmutable::setTestNow();
        }
    }
}
