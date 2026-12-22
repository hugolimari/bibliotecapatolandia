<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class HorarioAtencionTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_por_defecto_esta_abierto_todo_el_dia_para_pruebas_y_es_publico(): void
    {
        $res = $this->getJson('/api/horarios');
        $res->assertOk()->assertJsonCount(7);

        foreach ($res->json() as $dia) {
            $this->assertTrue($dia['abierto']);
            $this->assertTrue($dia['abierto_todo_el_dia']);
            $this->assertSame('00:00', $dia['hora_apertura']);
            $this->assertSame('23:59', $dia['hora_cierre']);
        }

        // Emite pase a las 22:30 porque está abierto todo el día por defecto
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-21 22:30:00'));
        $cajero = User::factory()->cajero()->create();
        Sanctum::actingAs($cajero);
        $this->postJson('/api/cajas/abrir', ['monto_inicial' => 50, 'observacion_apertura' => 'Prueba nocturna'])->assertCreated();

        $this->postJson('/api/pases', [
            'tipo' => 'por_dia',
            'nombre_visitante' => 'Lector Nocturno',
        ])->assertCreated()
            ->assertJsonPath('tarifa', '15.00');
    }

    public function test_solo_gerente_puede_modificar_horarios_y_valida_rangos(): void
    {
        $cajero = User::factory()->cajero()->create();
        Sanctum::actingAs($cajero);

        $this->putJson('/api/horarios', [
            'horarios' => [
                ['dia_semana' => 1, 'abierto' => true, 'abierto_todo_el_dia' => false, 'hora_apertura' => '08:30', 'hora_cierre' => '20:00'],
            ],
        ])->assertForbidden();

        $gerente = User::factory()->gerente()->create();
        Sanctum::actingAs($gerente);

        // Rechaza cierre <= apertura
        $this->putJson('/api/horarios', [
            'horarios' => [
                ['dia_semana' => 1, 'abierto' => true, 'abierto_todo_el_dia' => false, 'hora_apertura' => '20:00', 'hora_cierre' => '08:00'],
            ],
        ])->assertUnprocessable();

        // Actualiza lunes a horario 08:30 - 18:00 y domingo cerrado
        $this->putJson('/api/horarios', [
            'horarios' => [
                ['dia_semana' => 1, 'abierto' => true, 'abierto_todo_el_dia' => false, 'hora_apertura' => '08:30', 'hora_cierre' => '18:00'],
                ['dia_semana' => 7, 'abierto' => false, 'abierto_todo_el_dia' => false, 'hora_apertura' => '09:00', 'hora_cierre' => '18:00'],
            ],
        ])->assertOk()
            ->assertJsonPath('0.hora_cierre', '18:00')
            ->assertJsonPath('0.abierto_todo_el_dia', false)
            ->assertJsonPath('6.abierto', false);

        // Lunes 2026-12-21 a las 18:30 -> rechazado por cierre dinámico
        $this->postJson('/api/cajas/abrir', ['monto_inicial' => 50])->assertCreated();
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-21 18:30:00'));

        $this->postJson('/api/pases', [
            'tipo' => 'por_dia',
            'nombre_visitante' => 'Tarde',
        ])->assertUnprocessable();

        // Domingo 2026-12-20 -> rechazado por día cerrado
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-20 11:00:00'));
        $this->postJson('/api/pases', [
            'tipo' => 'por_dia',
            'nombre_visitante' => 'Domingo',
        ])->assertUnprocessable();
    }
}
