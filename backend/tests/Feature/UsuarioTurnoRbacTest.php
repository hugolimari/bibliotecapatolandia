<?php

namespace Tests\Feature;

use App\Models\Caja;
use App\Models\Turno;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class UsuarioTurnoRbacTest extends TestCase
{
    use RefreshDatabase;

    public function test_cajero_e_invitado_no_pueden_acceder_a_crud_usuarios_ni_turnos(): void
    {
        $cajero = User::factory()->cajero()->create();
        $invitado = User::factory()->create();

        Sanctum::actingAs($cajero);
        $this->getJson('/api/usuarios')->assertForbidden();
        $this->postJson('/api/usuarios', [])->assertForbidden();
        $this->getJson('/api/turnos')->assertForbidden();
        $this->postJson('/api/turnos', [])->assertForbidden();

        Sanctum::actingAs($invitado);
        $this->getJson('/api/usuarios')->assertForbidden();
        $this->getJson('/api/turnos/mis-turnos')->assertForbidden();
    }

    public function test_usuario_inactivo_con_token_es_bloqueado_por_rol_middleware(): void
    {
        $gerenteInactivo = User::factory()->gerente()->inactivo()->create();
        Sanctum::actingAs($gerenteInactivo);

        $this->getJson('/api/usuarios')->assertForbidden();
        $this->getJson('/api/auth/me')->assertForbidden();
    }

    public function test_gerente_puede_hacer_crud_completo_de_usuarios(): void
    {
        $gerente = User::factory()->gerente()->create();
        Sanctum::actingAs($gerente);

        $crear = $this->postJson('/api/usuarios', [
            'nombre' => 'Ana Cajera',
            'email' => 'ana.cajera@patolandia.bo',
            'password' => 'Cajero123!',
            'rol' => 'cajero',
            'cargo' => 'Cajera Tarde',
            'activo' => true,
        ]);

        $crear->assertCreated()
            ->assertJsonPath('rol', 'cajero')
            ->assertJsonPath('cargo', 'Cajera Tarde');

        $usuarioId = $crear->json('id');

        $this->getJson('/api/usuarios?rol=cajero')
            ->assertOk()
            ->assertJsonCount(1);

        $this->putJson("/api/usuarios/{$usuarioId}", [
            'cargo' => 'Cajera Mañana',
            'activo' => false,
        ])->assertOk()
            ->assertJsonPath('cargo', 'Cajera Mañana')
            ->assertJsonPath('activo', false);

        // No puede autoeliminarse
        $this->deleteJson("/api/usuarios/{$gerente->id}")
            ->assertUnprocessable();

        $this->deleteJson("/api/usuarios/{$usuarioId}")
            ->assertOk();

        $this->assertDatabaseMissing('users', ['id' => $usuarioId]);
    }

    public function test_gerente_gestiona_turnos_y_valida_rango_horario(): void
    {
        $gerente = User::factory()->gerente()->create();
        $cajero = User::factory()->cajero()->create();
        $invitado = User::factory()->create();

        Sanctum::actingAs($gerente);

        // Rechaza hora_fin <= hora_inicio
        $this->postJson('/api/turnos', [
            'empleado_id' => $cajero->id,
            'fecha' => '2026-12-10',
            'hora_inicio' => '14:00',
            'hora_fin' => '12:00',
        ])->assertUnprocessable();

        // Rechaza asignar turno a un invitado
        $this->postJson('/api/turnos', [
            'empleado_id' => $invitado->id,
            'fecha' => '2026-12-10',
            'hora_inicio' => '08:00',
            'hora_fin' => '14:00',
        ])->assertUnprocessable();

        $creado = $this->postJson('/api/turnos', [
            'empleado_id' => $cajero->id,
            'fecha' => '2026-12-10',
            'hora_inicio' => '08:00',
            'hora_fin' => '14:00',
            'observaciones' => 'Turno matutino',
        ]);

        $creado->assertCreated()
            ->assertJsonPath('empleado_id', $cajero->id);

        $turnoId = $creado->json('id');

        $this->putJson("/api/turnos/{$turnoId}", [
            'hora_fin' => '15:00',
        ])->assertOk();

        // Validación cruzada al actualizar solo hora_inicio
        $this->putJson("/api/turnos/{$turnoId}", [
            'hora_inicio' => '16:00',
        ])->assertUnprocessable();

        $this->deleteJson("/api/turnos/{$turnoId}")
            ->assertOk();

        $this->assertDatabaseMissing('turnos', ['id' => $turnoId]);
    }

    public function test_cajero_consulta_unicamente_sus_propios_turnos(): void
    {
        $cajero1 = User::factory()->cajero()->create();
        $cajero2 = User::factory()->cajero()->create();

        Turno::create([
            'empleado_id' => $cajero1->id,
            'fecha' => '2026-12-11',
            'hora_inicio' => '08:00:00',
            'hora_fin' => '14:00:00',
        ]);

        Turno::create([
            'empleado_id' => $cajero2->id,
            'fecha' => '2026-12-11',
            'hora_inicio' => '14:00:00',
            'hora_fin' => '20:00:00',
        ]);

        Sanctum::actingAs($cajero1);

        $this->getJson('/api/turnos/mis-turnos')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.empleado_id', $cajero1->id);
    }

    public function test_no_permite_eliminar_usuario_con_historial_y_rechaza_ids_y_filtros_invalidos(): void
    {
        $gerente = User::factory()->gerente()->create();
        $cajero = User::factory()->cajero()->create();

        Caja::create([
            'empleado_id' => $cajero->id,
            'fecha_apertura' => CarbonImmutable::now(),
            'monto_inicial' => '100.00',
            'abierta' => true,
        ]);

        Sanctum::actingAs($gerente);

        $this->deleteJson("/api/usuarios/{$cajero->id}")
            ->assertUnprocessable();
        $this->assertDatabaseHas('users', ['id' => $cajero->id]);

        // Rutas con ID no numérico devuelven 404 en lugar de error SQL 500
        $this->getJson('/api/catalogo/abc')->assertNotFound();
        $this->getJson('/api/usuarios/abc')->assertNotFound();
        $this->getJson('/api/turnos/abc')->assertNotFound();
        $this->getJson('/api/libros/abc')->assertNotFound();
        $this->getJson('/api/cajas/abc/movimientos')->assertNotFound();

        // Filtros inválidos devuelven 422
        $this->getJson('/api/turnos?fecha=invalida')->assertUnprocessable();
        $this->getJson('/api/ventas?desde=invalida')->assertUnprocessable();
    }
}
