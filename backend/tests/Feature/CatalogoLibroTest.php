<?php

namespace Tests\Feature;

use App\Models\Caja;
use App\Models\DetalleVenta;
use App\Models\Libro;
use App\Models\User;
use App\Models\Venta;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CatalogoLibroTest extends TestCase
{
    use RefreshDatabase;

    public function test_catalogo_publico_filtra_por_termino_categoria_y_disponibilidad(): void
    {
        $libroProgramacion = Libro::create([
            'isbn' => '978-0132350884',
            'titulo' => 'Código Limpio',
            'autor' => 'Robert C. Martin',
            'categoria' => 'Programación',
            'descripcion' => 'Buenas prácticas y refactorización.',
            'precio_venta' => '185.00',
            'stock_venta' => 5,
            'stock_sala' => 2,
        ]);

        Libro::create([
            'isbn' => '978-8497592208',
            'titulo' => 'Cien Años de Soledad',
            'autor' => 'Gabriel García Márquez',
            'categoria' => 'Literatura',
            'descripcion' => 'Novela del realismo mágico.',
            'precio_venta' => '95.00',
            'stock_venta' => 0,
            'stock_sala' => 3,
        ]);

        Libro::create([
            'isbn' => '978-1449373320',
            'titulo' => 'Diseño de Aplicaciones Intensivas en Datos',
            'autor' => 'Martin Kleppmann',
            'categoria' => 'Programación',
            'descripcion' => 'PostgreSQL y sistemas distribuidos.',
            'precio_venta' => '225.00',
            'stock_venta' => 4,
            'stock_sala' => 0,
        ]);

        $this->getJson('/api/catalogo')
            ->assertOk()
            ->assertJsonCount(3);

        // Filtro por q (coincidencia en autor/descripción insensible a mayúsculas)
        $this->getJson('/api/catalogo?q=martin')
            ->assertOk()
            ->assertJsonCount(2);

        $this->getJson('/api/catalogo?q=postgresql')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.isbn', '978-1449373320');

        // Filtro por categoría y disponibilidad en venta
        $this->getJson('/api/catalogo?categoria=Literatura&disponible_venta=1')
            ->assertOk()
            ->assertJsonCount(0);

        $this->getJson('/api/catalogo?categoria=Literatura&disponible_sala=1')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.titulo', 'Cien Años de Soledad');

        // Filtro combinado venta + sala
        $this->getJson('/api/catalogo?disponible_venta=1&disponible_sala=1')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $libroProgramacion->id);

        // Detalle público
        $this->getJson("/api/catalogo/{$libroProgramacion->id}")
            ->assertOk()
            ->assertJsonPath('titulo', 'Código Limpio');

        $this->getJson('/api/catalogo/999999')
            ->assertNotFound();
    }

    public function test_cajero_e_invitado_no_pueden_escribir_en_crud_de_libros(): void
    {
        $libro = Libro::create([
            'isbn' => '978-0135957059',
            'titulo' => 'El Programador Pragmático',
            'autor' => 'David Thomas',
            'categoria' => 'Programación',
            'precio_venta' => '170.00',
            'stock_venta' => 3,
            'stock_sala' => 1,
        ]);

        $payload = [
            'isbn' => '978-0000000001',
            'titulo' => 'Libro Nuevo',
            'autor' => 'Autor',
            'categoria' => 'Literatura',
            'precio_venta' => 50,
            'stock_venta' => 2,
            'stock_sala' => 1,
        ];

        $this->postJson('/api/libros', $payload)->assertUnauthorized();

        $invitado = User::factory()->create();
        Sanctum::actingAs($invitado);
        $this->postJson('/api/libros', $payload)->assertForbidden();
        $this->putJson("/api/libros/{$libro->id}", ['precio_venta' => 180])->assertForbidden();
        $this->deleteJson("/api/libros/{$libro->id}")->assertForbidden();

        $cajero = User::factory()->cajero()->create();
        Sanctum::actingAs($cajero);
        $this->getJson('/api/libros')->assertForbidden();
        $this->postJson('/api/libros', $payload)->assertForbidden();
        $this->putJson("/api/libros/{$libro->id}", ['precio_venta' => 180])->assertForbidden();
        $this->deleteJson("/api/libros/{$libro->id}")->assertForbidden();
    }

    public function test_gerente_puede_hacer_crud_completo_de_libros_con_validaciones(): void
    {
        $gerente = User::factory()->gerente()->create();
        Sanctum::actingAs($gerente);

        // Rechaza valores negativos
        $this->postJson('/api/libros', [
            'isbn' => '978-1111111111',
            'titulo' => 'Inválido',
            'autor' => 'Autor',
            'categoria' => 'Literatura',
            'precio_venta' => -10,
            'stock_venta' => -1,
            'stock_sala' => -2,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['precio_venta', 'stock_venta', 'stock_sala']);

        // Creación válida
        $creado = $this->postJson('/api/libros', [
            'isbn' => '978-8499890944',
            'titulo' => '1984',
            'autor' => 'George Orwell',
            'categoria' => 'Literatura',
            'descripcion' => 'Distopía clásica.',
            'precio_venta' => 85.5,
            'stock_venta' => 10,
            'stock_sala' => 4,
        ]);

        $creado->assertCreated()
            ->assertJsonPath('isbn', '978-8499890944')
            ->assertJsonPath('precio_venta', '85.50')
            ->assertJsonPath('stock_venta', 10)
            ->assertJsonPath('stock_sala', 4);

        $libroId = $creado->json('id');

        // Rechaza ISBN duplicado
        $this->postJson('/api/libros', [
            'isbn' => '978-8499890944',
            'titulo' => 'Duplicado',
            'autor' => 'Otro',
            'categoria' => 'Literatura',
            'precio_venta' => 50,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['isbn']);

        // Actualización manteniendo su propio ISBN
        $this->putJson("/api/libros/{$libroId}", [
            'isbn' => '978-8499890944',
            'precio_venta' => 90,
            'stock_venta' => 12,
        ])->assertOk()
            ->assertJsonPath('precio_venta', '90.00')
            ->assertJsonPath('stock_venta', 12);

        $this->getJson("/api/libros/{$libroId}")
            ->assertOk()
            ->assertJsonPath('titulo', '1984');

        $this->deleteJson("/api/libros/{$libroId}")
            ->assertOk();

        $this->assertDatabaseMissing('libros', ['id' => $libroId]);
    }

    public function test_gerente_no_puede_eliminar_libro_con_ventas_asociadas(): void
    {
        $gerente = User::factory()->gerente()->create();
        $cajero = User::factory()->cajero()->create();

        $libro = Libro::create([
            'isbn' => '978-8437604947',
            'titulo' => 'Pedro Páramo',
            'autor' => 'Juan Rulfo',
            'categoria' => 'Literatura',
            'precio_venta' => '75.00',
            'stock_venta' => 5,
            'stock_sala' => 2,
        ]);

        $caja = Caja::create([
            'empleado_id' => $cajero->id,
            'fecha_apertura' => CarbonImmutable::now(),
            'monto_inicial' => '100.00',
            'abierta' => true,
        ]);

        $venta = Venta::create([
            'caja_id' => $caja->id,
            'cajero_id' => $cajero->id,
            'fecha' => CarbonImmutable::now(),
            'total' => '75.00',
            'metodo_pago' => 'efectivo',
        ]);

        DetalleVenta::create([
            'venta_id' => $venta->id,
            'libro_id' => $libro->id,
            'cantidad' => 1,
            'precio_unitario' => '75.00',
            'subtotal' => '75.00',
        ]);

        Sanctum::actingAs($gerente);

        $this->deleteJson("/api/libros/{$libro->id}")
            ->assertUnprocessable();

        $this->assertDatabaseHas('libros', ['id' => $libro->id]);
    }
}
