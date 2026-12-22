<?php

namespace Tests\Feature;

use App\Models\HorarioAtencion;
use App\Models\Libro;
use App\Models\PrestamoSala;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PrestamoSalaTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_invitado_no_puede_acceder_a_prestamos_sala(): void
    {
        $this->getJson('/api/prestamos-sala')->assertUnauthorized();
        $invitado = User::factory()->create();
        Sanctum::actingAs($invitado);
        $this->getJson('/api/prestamos-sala')->assertForbidden();
        $this->postJson('/api/prestamos-sala', [])->assertForbidden();
    }

    public function test_ciclo_completo_prestamo_y_devolucion_controla_stock_sala_y_bloquea_pausa(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-21 22:30:00')); // Abierto 24 h por defecto

        $cajero = User::factory()->cajero()->create();
        $libro = Libro::create([
            'isbn' => '978-0132350884',
            'titulo' => 'Código Limpio',
            'autor' => 'Robert C. Martin',
            'categoria' => 'Programación',
            'precio_venta' => '180.00',
            'stock_venta' => 5,
            'stock_sala' => 1,
        ]);

        Sanctum::actingAs($cajero);
        $this->postJson('/api/cajas/abrir', ['monto_inicial' => 50, 'observacion_apertura' => 'Prueba nocturna'])->assertCreated();

        $paseCodigo = $this->postJson('/api/pases', [
            'tipo' => 'por_hora',
            'minutos_totales' => 60,
            'nombre_visitante' => 'Ana Lectora',
        ])->assertCreated()->json('codigo');

        // Rechaza préstamo si el pase aún está en estado emitido
        $this->postJson('/api/prestamos-sala', [
            'pase_codigo' => $paseCodigo,
            'libro_id' => $libro->id,
        ])->assertUnprocessable();

        // Valida ingreso del pase -> activo
        $this->postJson("/api/pases/{$paseCodigo}/validar-ingreso")->assertOk()->assertJsonPath('permitido', true);

        // Presta libro: descuenta solo stock_sala (1 -> 0), stock_venta intacto (5)
        $resPrestamo = $this->postJson('/api/prestamos-sala', [
            'pase_codigo' => $paseCodigo,
            'libro_id' => $libro->id,
            'observaciones' => 'Mesa 3',
        ])->assertCreated()
            ->assertJsonPath('estado', 'prestado')
            ->assertJsonPath('libro.stock_sala', 0)
            ->assertJsonPath('libro.stock_venta', 5);

        $codigoPrestamo = $resPrestamo->json('codigo');
        $this->assertStringStartsWith('PR-', $codigoPrestamo);

        // Rechaza préstamo duplicado del mismo título al mismo pase
        $this->postJson('/api/prestamos-sala', [
            'pase_codigo' => $paseCodigo,
            'libro_id' => $libro->id,
        ])->assertUnprocessable();

        // Rechaza préstamo cuando stock_sala es 0 para otro lector
        $pase2 = $this->postJson('/api/pases', [
            'tipo' => 'por_dia',
            'nombre_visitante' => 'Segundo Lector',
        ])->assertCreated()->json('codigo');
        $this->postJson("/api/pases/{$pase2}/validar-ingreso")->assertOk();

        $this->postJson('/api/prestamos-sala', [
            'pase_codigo' => $pase2,
            'libro_id' => $libro->id,
        ])->assertUnprocessable();

        // Bloquea pausar pase mientras mantiene un libro sin devolver
        $this->postJson("/api/pases/{$paseCodigo}/pausar")->assertUnprocessable();

        // Listado encuentra el préstamo por código PR-
        $this->getJson("/api/prestamos-sala?q={$codigoPrestamo}")
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.codigo', $codigoPrestamo);

        // Devuelve el libro -> restituye stock_sala (0 -> 1)
        $this->postJson("/api/prestamos-sala/{$codigoPrestamo}/devolver", [
            'observaciones' => 'Sin daños',
        ])->assertOk()
            ->assertJsonPath('estado', 'devuelto')
            ->assertJsonPath('libro.stock_sala', 1);

        // Doble devolución es rechazada
        $this->postJson("/api/prestamos-sala/{$codigoPrestamo}/devolver")->assertUnprocessable();

        // Ahora sí permite pausar el pase
        $this->postJson("/api/pases/{$paseCodigo}/pausar")
            ->assertOk()
            ->assertJsonPath('estado', 'pausado');

        $this->assertSame(1, $libro->fresh()->stock_sala);
        $this->assertSame(5, $libro->fresh()->stock_venta);
        $this->assertDatabaseHas('prestamos_sala', [
            'codigo' => $codigoPrestamo,
            'estado' => 'devuelto',
        ]);
    }

    public function test_rechaza_prestamo_fuera_de_horario_configurado(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-21 15:00:00')); // Lunes
        $cajero = User::factory()->cajero()->create();
        $libro = Libro::create([
            'isbn' => '978-8497592208',
            'titulo' => 'Cien Años de Soledad',
            'autor' => 'Gabriel García Márquez',
            'categoria' => 'Literatura',
            'precio_venta' => '95.00',
            'stock_venta' => 10,
            'stock_sala' => 2,
        ]);

        Sanctum::actingAs($cajero);
        $this->postJson('/api/cajas/abrir', ['monto_inicial' => 50, 'observacion_apertura' => 'Apertura'])->assertCreated();

        $paseCodigo = $this->postJson('/api/pases', [
            'tipo' => 'mensual',
            'nombre_visitante' => 'Socio Mensual',
        ])->assertCreated()->json('codigo');
        $this->postJson("/api/pases/{$paseCodigo}/validar-ingreso")->assertOk();

        // Configurar lunes 08:30–18:00 y probar a las 19:00
        HorarioAtencion::where('dia_semana', 1)->update([
            'abierto' => true,
            'abierto_todo_el_dia' => false,
            'hora_apertura' => '08:30:00',
            'hora_cierre' => '18:00:00',
        ]);

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-21 19:00:00'));
        $this->postJson('/api/prestamos-sala', [
            'pase_codigo' => $paseCodigo,
            'libro_id' => $libro->id,
        ])->assertUnprocessable();

        $this->assertSame(0, PrestamoSala::query()->count());
        $this->assertSame(2, $libro->fresh()->stock_sala);
    }
}
