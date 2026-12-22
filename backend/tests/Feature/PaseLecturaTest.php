<?php

namespace Tests\Feature;

use App\Models\HorarioAtencion;
use App\Models\MovimientoCaja;
use App\Models\PaseLectura;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PaseLecturaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->configurarHorarioHabitual();
    }

    private function configurarHorarioHabitual(): void
    {
        for ($dia = 1; $dia <= 5; $dia++) {
            HorarioAtencion::where('dia_semana', $dia)->update([
                'abierto' => true,
                'abierto_todo_el_dia' => false,
                'hora_apertura' => '08:30:00',
                'hora_cierre' => '20:30:00',
            ]);
        }
        HorarioAtencion::where('dia_semana', 6)->update([
            'abierto' => true,
            'abierto_todo_el_dia' => false,
            'hora_apertura' => '09:30:00',
            'hora_cierre' => '19:00:00',
        ]);
        HorarioAtencion::where('dia_semana', 7)->update([
            'abierto' => false,
            'abierto_todo_el_dia' => false,
            'hora_apertura' => '09:30:00',
            'hora_cierre' => '19:00:00',
        ]);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_invitado_no_puede_acceder_a_pases_y_emision_exige_caja_abierta(): void
    {
        $this->getJson('/api/pases')->assertUnauthorized();
        $this->postJson('/api/pases', [])->assertUnauthorized();

        $invitado = User::factory()->create();
        Sanctum::actingAs($invitado);

        $this->getJson('/api/pases')->assertForbidden();
        $this->postJson('/api/pases', ['tipo' => 'por_dia'])->assertForbidden();

        $cajero = User::factory()->cajero()->create();
        Sanctum::actingAs($cajero);

        $this->postJson('/api/pases', [
            'tipo' => 'por_dia',
            'nombre_visitante' => 'Lector sin caja',
        ])->assertUnprocessable()
            ->assertJsonPath('message', 'Debes tener una caja abierta para emitir pases de lectura.');
    }

    public function test_emision_asigna_tarifas_y_vigencias_en_servidor_ignorando_tarifa_cliente(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-08 10:15:00'));

        $cajero = User::factory()->cajero()->create();
        $lector = User::factory()->create();
        Sanctum::actingAs($cajero);

        $cajaId = $this->postJson('/api/cajas/abrir', [
            'monto_inicial' => 100,
            'observacion_apertura' => 'Apertura de prueba',
        ])->json('id');

        // Requiere minutos_totales cuando tipo = por_hora y solo permite 1, 2, 3 o 4 horas (60, 120, 180, 240)
        $this->postJson('/api/pases', [
            'tipo' => 'por_hora',
            'nombre_visitante' => 'Sin minutos',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['minutos_totales']);

        foreach ([30, 90, 150, 300] as $minutosInvalidos) {
            $this->postJson('/api/pases', [
                'tipo' => 'por_hora',
                'minutos_totales' => $minutosInvalidos,
                'nombre_visitante' => 'Duración inválida',
            ])->assertUnprocessable()
                ->assertJsonValidationErrors(['minutos_totales']);
        }

        // Pase por_hora (120 minutos -> 2 horas cobradas = 10.00 Bs), ignorando tarifa cliente
        $paseHora = $this->postJson('/api/pases', [
            'tipo' => 'por_hora',
            'minutos_totales' => 120,
            'nombre_visitante' => 'Visitante Temporal',
            'tarifa' => 0.01,
            'metodo_pago' => 'qr',
        ]);

        $paseHora->assertCreated()
            ->assertJsonPath('tipo', 'por_hora')
            ->assertJsonPath('tarifa', '10.00')
            ->assertJsonPath('estado', 'emitido')
            ->assertJsonPath('minutos_totales', 120)
            ->assertJsonPath('minutos_consumidos', 0)
            ->assertJsonPath('fecha_inicio_vigencia', null);

        $codigoHora = $paseHora->json('codigo');
        $this->assertStringStartsWith('PL-', $codigoHora);

        $paseHoraDb = PaseLectura::where('codigo', $codigoHora)->firstOrFail();
        $this->assertSame('2026-12-08 20:30:00', $paseHoraDb->fecha_fin_vigencia->format('Y-m-d H:i:s'));

        $movHora = MovimientoCaja::where('origen_tipo', 'pase_lectura')
            ->where('origen_id', $paseHoraDb->id)
            ->firstOrFail();
        $this->assertSame($cajaId, $movHora->caja_id);
        $this->assertSame('ingreso', $movHora->tipo_movimiento);
        $this->assertSame('10.00', $movHora->monto);
        $this->assertSame('qr', $movHora->metodo_pago);

        // Pase por_dia (Hasta el cierre) = 15.00 Bs, desde compra hasta cierre 20:30:00 L-V, metodo_pago por defecto efectivo
        $paseDia = $this->postJson('/api/pases', [
            'tipo' => 'por_dia',
            'nombre_visitante' => 'Visitante Día',
            'tarifa' => 5.00,
        ])->assertCreated()
            ->assertJsonPath('tarifa', '15.00')
            ->assertJsonPath('estado', 'emitido')
            ->assertJsonPath('minutos_totales', null);

        $paseDiaDb = PaseLectura::findOrFail($paseDia->json('id'));
        $this->assertSame('2026-12-08 10:15:00', $paseDiaDb->fecha_inicio_vigencia->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-08 20:30:00', $paseDiaDb->fecha_fin_vigencia->format('Y-m-d H:i:s'));

        $movDia = MovimientoCaja::where('origen_tipo', 'pase_lectura')
            ->where('origen_id', $paseDiaDb->id)
            ->firstOrFail();
        $this->assertSame('efectivo', $movDia->metodo_pago);
        $this->assertSame('15.00', $movDia->monto);
        $this->assertStringContainsString('hasta el cierre', $movDia->descripcion);

        // Pase mensual = 100.00 Bs, vigencia +30 días desde emisión
        $paseMensual = $this->postJson('/api/pases', [
            'tipo' => 'mensual',
            'usuario_id' => $lector->id,
            'tarifa' => 1.00,
        ])->assertCreated()
            ->assertJsonPath('tarifa', '100.00')
            ->assertJsonPath('estado', 'emitido')
            ->assertJsonPath('usuario_id', $lector->id);

        $paseMensualDb = PaseLectura::findOrFail($paseMensual->json('id'));
        $this->assertSame('2026-12-08 10:15:00', $paseMensualDb->fecha_inicio_vigencia->format('Y-m-d H:i:s'));
        $this->assertSame('2027-01-07 10:15:00', $paseMensualDb->fecha_fin_vigencia->format('Y-m-d H:i:s'));

        // Listado con filtros
        $this->getJson('/api/pases?tipo=mensual')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.codigo', $paseMensualDb->codigo);

        $this->getJson('/api/pases?estado=emitido')
            ->assertOk()
            ->assertJsonCount(3);
    }

    public function test_ciclo_completo_pase_por_hora_emitido_activo_pausado_activo_expirado(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-08 10:00:00'));

        $cajero = User::factory()->cajero()->create();
        Sanctum::actingAs($cajero);

        $this->postJson('/api/cajas/abrir', ['monto_inicial' => 50, 'observacion_apertura' => 'Apertura de prueba'])->assertCreated();

        $codigo = $this->postJson('/api/pases', [
            'tipo' => 'por_hora',
            'minutos_totales' => 120,
            'nombre_visitante' => 'Ana Lectora',
        ])->assertCreated()->json('codigo');

        // Primer ingreso: emitido -> activo
        $this->postJson("/api/pases/{$codigo}/validar-ingreso")
            ->assertOk()
            ->assertJsonPath('permitido', true)
            ->assertJsonPath('pase.estado', 'activo')
            ->assertJsonPath('pase.minutos_consumidos', 0);

        $pase = PaseLectura::where('codigo', $codigo)->firstOrFail();
        $this->assertNotNull($pase->fecha_inicio_vigencia);
        $this->assertSame('2026-12-08 10:00:00', $pase->ultima_entrada_at->format('Y-m-d H:i:s'));

        // Doble ingreso sin pausar primero es rechazado para pase por_hora activo
        $this->postJson("/api/pases/{$codigo}/validar-ingreso")
            ->assertOk()
            ->assertJsonPath('permitido', false)
            ->assertJsonPath('pase.estado', 'activo');

        // Pasa 45 minutos y realiza salida temporal -> pausado (45 min consumidos)
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-08 10:45:00'));
        $this->postJson("/api/pases/{$codigo}/pausar")
            ->assertOk()
            ->assertJsonPath('estado', 'pausado')
            ->assertJsonPath('minutos_consumidos', 45);

        // No se puede volver a pausar un pase ya pausado
        $this->postJson("/api/pases/{$codigo}/pausar")
            ->assertUnprocessable();

        // Reingreso tras 20 minutos fuera -> pausado -> activo (mantiene 45 min consumidos)
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-08 11:05:00'));
        $this->postJson("/api/pases/{$codigo}/validar-ingreso")
            ->assertOk()
            ->assertJsonPath('permitido', true)
            ->assertJsonPath('pase.estado', 'activo')
            ->assertJsonPath('pase.minutos_consumidos', 45);

        // Pasan 80 minutos (45 + 80 = 125 >= 120): al pausar o validar transiciona a expirado con tope 120
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-08 12:25:00'));
        $this->postJson("/api/pases/{$codigo}/pausar")
            ->assertOk()
            ->assertJsonPath('estado', 'expirado')
            ->assertJsonPath('minutos_consumidos', 120);

        // Validador deniega ingreso tras expiración
        $this->postJson("/api/pases/{$codigo}/validar-ingreso")
            ->assertOk()
            ->assertJsonPath('permitido', false)
            ->assertJsonPath('pase.estado', 'expirado');
    }

    public function test_pase_emitido_expira_al_cierre_del_dia_y_no_pasa_al_siguiente(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-08 16:00:00')); // Martes -> cierre 20:30

        $cajero = User::factory()->cajero()->create();
        Sanctum::actingAs($cajero);

        $this->postJson('/api/cajas/abrir', ['monto_inicial' => 50, 'observacion_apertura' => 'Apertura de prueba'])->assertCreated();

        $codigoHora = $this->postJson('/api/pases', [
            'tipo' => 'por_hora',
            'minutos_totales' => 60,
            'nombre_visitante' => 'Tardío Uno',
        ])->assertCreated()->json('codigo');

        $codigoDia = $this->postJson('/api/pases', [
            'tipo' => 'por_dia',
            'nombre_visitante' => 'Tardío Dos',
        ])->assertCreated()->json('codigo');

        // A las 20:30:00 exactas sigue dentro de vigencia
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-08 20:30:00'));
        $this->getJson("/api/pases/{$codigoHora}")
            ->assertOk()
            ->assertJsonPath('estado', 'emitido');

        // A las 20:30:01 del mismo día ambos transicionan perezosamente a expirado
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-08 20:30:01'));

        $this->getJson("/api/pases/{$codigoHora}")
            ->assertOk()
            ->assertJsonPath('estado', 'expirado');

        $this->assertDatabaseHas('pases_lectura', [
            'codigo' => $codigoHora,
            'estado' => 'expirado',
        ]);

        $this->postJson("/api/pases/{$codigoDia}/validar-ingreso")
            ->assertOk()
            ->assertJsonPath('permitido', false)
            ->assertJsonPath('pase.estado', 'expirado');
    }

    public function test_corte_de_sabado_es_19_00_y_rechaza_emision_sin_tiempo_o_tras_cierre(): void
    {
        $cajero = User::factory()->cajero()->create();
        Sanctum::actingAs($cajero);
        $this->postJson('/api/cajas/abrir', ['monto_inicial' => 50, 'observacion_apertura' => 'Apertura de prueba'])->assertCreated();

        // Sábado 2026-12-12 a las 17:30 -> cierre 19:00 (quedan 90 min)
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-12 17:30:00'));

        $paseSabado = $this->postJson('/api/pases', [
            'tipo' => 'por_dia',
            'nombre_visitante' => 'Lector Sábado',
        ])->assertCreated();

        $paseSabadoDb = PaseLectura::findOrFail($paseSabado->json('id'));
        $this->assertSame('2026-12-12 19:00:00', $paseSabadoDb->fecha_fin_vigencia->format('Y-m-d H:i:s'));

        // Con 90 min restantes permite 60 min pero rechaza 120 min
        $this->postJson('/api/pases', [
            'tipo' => 'por_hora',
            'minutos_totales' => 120,
            'nombre_visitante' => 'Lector Sin Tiempo',
        ])->assertUnprocessable();

        $this->postJson('/api/pases', [
            'tipo' => 'por_hora',
            'minutos_totales' => 60,
            'nombre_visitante' => 'Lector Una Hora',
        ])->assertCreated();

        // Tras el cierre (19:00:00+) rechaza por_dia y por_hora, pero permite mensual
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-12 19:05:00'));

        $this->postJson('/api/pases', [
            'tipo' => 'por_dia',
            'nombre_visitante' => 'Después de cierre',
        ])->assertUnprocessable();

        $this->postJson('/api/pases', [
            'tipo' => 'por_hora',
            'minutos_totales' => 60,
            'nombre_visitante' => 'Después de cierre',
        ])->assertUnprocessable();

        $this->postJson('/api/pases', [
            'tipo' => 'mensual',
            'nombre_visitante' => 'Socio Nocturno',
        ])->assertCreated()
            ->assertJsonPath('tarifa', '100.00');
    }

    public function test_listado_de_pases_sincroniza_expiracion_perezosa(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-08 16:00:00'));

        $cajero = User::factory()->cajero()->create();
        Sanctum::actingAs($cajero);

        $this->postJson('/api/cajas/abrir', ['monto_inicial' => 50, 'observacion_apertura' => 'Apertura de prueba'])->assertCreated();

        $codigo = $this->postJson('/api/pases', [
            'tipo' => 'por_dia',
            'nombre_visitante' => 'Lector Listado',
        ])->assertCreated()->json('codigo');

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-09 08:00:00'));

        $this->getJson('/api/pases?estado=emitido')
            ->assertOk()
            ->assertJsonCount(0);

        $this->getJson('/api/pases?estado=expirado')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.codigo', $codigo)
            ->assertJsonPath('0.estado', 'expirado');
    }

    public function test_pase_por_dia_y_mensual_no_se_pausan_y_cancelacion_es_exclusiva_de_gerente(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-08 09:00:00'));

        $gerente = User::factory()->gerente()->create();
        $cajero = User::factory()->cajero()->create();

        Sanctum::actingAs($cajero);
        $this->postJson('/api/cajas/abrir', ['monto_inicial' => 100, 'observacion_apertura' => 'Apertura de prueba'])->assertCreated();

        $codigoMensual = $this->postJson('/api/pases', [
            'tipo' => 'mensual',
            'nombre_visitante' => 'Socio Mensual',
        ])->assertCreated()->json('codigo');

        // Primer ingreso en día 1
        $this->postJson("/api/pases/{$codigoMensual}/validar-ingreso")
            ->assertOk()
            ->assertJsonPath('permitido', true)
            ->assertJsonPath('pase.estado', 'activo');

        // No permite pausar pases mensuales
        $this->postJson("/api/pases/{$codigoMensual}/pausar")
            ->assertUnprocessable();

        // Puede volver a ingresar en día 10 dentro de los 30 días
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-18 11:00:00'));
        $this->postJson("/api/pases/{$codigoMensual}/validar-ingreso")
            ->assertOk()
            ->assertJsonPath('permitido', true)
            ->assertJsonPath('pase.estado', 'activo');

        // Cajero no puede cancelar pase
        $this->postJson("/api/pases/{$codigoMensual}/cancelar")
            ->assertForbidden();

        // Gerente cancela el pase
        Sanctum::actingAs($gerente);
        $this->postJson("/api/pases/{$codigoMensual}/cancelar")
            ->assertOk()
            ->assertJsonPath('estado', 'cancelado');

        // No puede volver a cancelarse ni validar ingreso
        $this->postJson("/api/pases/{$codigoMensual}/cancelar")
            ->assertUnprocessable();

        $this->postJson("/api/pases/{$codigoMensual}/validar-ingreso")
            ->assertOk()
            ->assertJsonPath('permitido', false)
            ->assertJsonPath('pase.estado', 'cancelado');

        // Código inexistente devuelve 404
        $this->getJson('/api/pases/PL-NOEXISTE')
            ->assertNotFound();
    }

    public function test_rechaza_pase_totalmente_anonimo_sin_usuario_ni_visitante(): void
    {
        $cajero = User::factory()->cajero()->create();
        Sanctum::actingAs($cajero);
        $this->postJson('/api/cajas/abrir', ['monto_inicial' => 50, 'observacion_apertura' => 'Apertura de prueba'])->assertCreated();

        $this->postJson('/api/pases', [
            'tipo' => 'por_dia',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['usuario_id', 'nombre_visitante']);
    }
}
