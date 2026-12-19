<?php

namespace Tests\Feature;

use App\Models\Caja;
use App\Models\DetalleVenta;
use App\Models\Libro;
use App\Models\User;
use App\Models\Venta;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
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

    public function test_gerente_puede_subir_reemplazar_y_eliminar_portada_de_libro(): void
    {
        Storage::fake('public');
        $gerente = User::factory()->gerente()->create();
        Sanctum::actingAs($gerente);

        // JPEG mínimo válido 1x1 (no requiere extensión GD en el entorno de pruebas)
        $jpegMinimo = base64_decode(
            '/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////'
            .'wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA='
        );
        // PNG mínimo válido 1x1
        $pngMinimo = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='
        );

        $imagenInicial = UploadedFile::fake()->createWithContent('portada1.jpg', $jpegMinimo);

        $creado = $this->post('/api/libros', [
            'isbn' => '978-0132350884',
            'titulo' => 'Código Limpio',
            'autor' => 'Robert C. Martin',
            'categoria' => 'Programación',
            'precio_venta' => '185.00',
            'stock_venta' => 5,
            'stock_sala' => 2,
            'portada' => $imagenInicial,
        ], ['Accept' => 'application/json']);

        $creado->assertCreated();
        $rutaInicial = $creado->json('portada_url');
        $this->assertNotNull($rutaInicial);
        $this->assertStringStartsWith('/storage/portadas/', $rutaInicial);
        Storage::disk('public')->assertExists(str_replace('/storage/', '', $rutaInicial));

        $libroId = $creado->json('id');

        // Reemplazo con nueva imagen vía _method=PUT
        $imagenNueva = UploadedFile::fake()->createWithContent('portada2.png', $pngMinimo);
        $actualizado = $this->post("/api/libros/{$libroId}", [
            '_method' => 'PUT',
            'portada' => $imagenNueva,
        ], ['Accept' => 'application/json']);

        $actualizado->assertOk();
        $rutaNueva = $actualizado->json('portada_url');
        $this->assertNotSame($rutaInicial, $rutaNueva);
        Storage::disk('public')->assertMissing(str_replace('/storage/', '', $rutaInicial));
        Storage::disk('public')->assertExists(str_replace('/storage/', '', $rutaNueva));

        // Quitar portada deja portada_url en null y borra el archivo
        $sinPortada = $this->putJson("/api/libros/{$libroId}", [
            'eliminar_portada' => true,
        ]);

        $sinPortada->assertOk()
            ->assertJsonPath('portada_url', null);
        Storage::disk('public')->assertMissing(str_replace('/storage/', '', $rutaNueva));
    }

    public function test_gerente_puede_buscar_portada_externa_y_descargar_url_al_guardar(): void
    {
        Storage::fake('public');
        $jpegValido = base64_decode(
            '/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////'
            .'wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA='
        ).str_repeat("\0", 1500);

        Http::fake([
            'covers.openlibrary.org/*' => Http::response($jpegValido, 200, [
                'Content-Type' => 'image/jpeg',
            ]),
        ]);

        $gerente = User::factory()->gerente()->create();
        Sanctum::actingAs($gerente);

        $busqueda = $this->getJson('/api/libros/buscar-portada?isbn=978-0132350884');
        $busqueda->assertOk()
            ->assertJsonPath('encontrada', true)
            ->assertJsonPath('fuente', 'Open Library');

        $creado = $this->postJson('/api/libros', [
            'isbn' => '978-0132350884',
            'titulo' => 'Código Limpio',
            'autor' => 'Robert C. Martin',
            'categoria' => 'Programación',
            'precio_venta' => 185,
            'portada_url' => $busqueda->json('portada_url'),
        ]);

        $creado->assertCreated();
        $rutaGuardada = $creado->json('portada_url');
        $this->assertStringStartsWith('/storage/portadas/', $rutaGuardada);
        Storage::disk('public')->assertExists(str_replace('/storage/', '', $rutaGuardada));
    }

    public function test_rechaza_ssrf_path_traversal_y_notacion_cientifica_en_libros(): void
    {
        $gerente = User::factory()->gerente()->create();
        Sanctum::actingAs($gerente);

        $base = [
            'isbn' => '978-0000000099',
            'titulo' => 'Libro Seguridad',
            'autor' => 'Autor',
            'categoria' => 'Programación',
            'precio_venta' => '100.00',
        ];

        foreach ([
            'http://127.0.0.1/admin',
            'http://localhost:8001/predict',
            'http://[::1]/secret.jpg',
            'http://169.254.169.254/latest/meta-data',
            'http://192.168.1.10/cover.jpg',
            '/storage/../.env',
            '/portadas/..\\secret.jpg',
            '/storage/otro-dir/archivo.jpg',
        ] as $urlInsegura) {
            $this->postJson('/api/libros', array_merge($base, ['portada_url' => $urlInsegura]))
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['portada_url']);
        }

        $this->postJson('/api/libros', array_merge($base, ['precio_venta' => '1e2']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['precio_venta']);

        $this->postJson('/api/libros', array_merge($base, ['precio_venta' => '12.345']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['precio_venta']);
    }

    public function test_catalogo_soporta_paginacion_opcional_limit_y_per_page_y_valida_filtros(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            Libro::create([
                'isbn' => "978-000000010{$i}",
                'titulo' => "Libro Paginado {$i}",
                'autor' => "Autor {$i}",
                'categoria' => 'Programación',
                'precio_venta' => '100.00',
                'stock_venta' => 5,
                'stock_sala' => 2,
            ]);
        }

        // Con limit devuelve colección acotada
        $this->getJson('/api/catalogo?limit=2')
            ->assertOk()
            ->assertJsonCount(2);

        // Con per_page devuelve estructura paginada estándar
        $this->getJson('/api/catalogo?per_page=2&page=2')
            ->assertOk()
            ->assertJsonPath('current_page', 2)
            ->assertJsonPath('total', 5)
            ->assertJsonCount(2, 'data');

        // Rechaza parámetros inválidos con 422
        $this->getJson('/api/catalogo?per_page=0')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['per_page']);

        // Paginación también funciona en /api/libros para gerencia
        $gerente = User::factory()->gerente()->create();
        Sanctum::actingAs($gerente);

        $this->getJson('/api/libros?per_page=2&page=2')
            ->assertOk()
            ->assertJsonPath('current_page', 2)
            ->assertJsonPath('total', 5)
            ->assertJsonCount(2, 'data');
    }

    public function test_gerente_puede_agregar_existencias_de_forma_incremental_y_valida_permisos(): void
    {
        $libro = Libro::create([
            'isbn' => '978-0201633610',
            'titulo' => 'Patrones de Diseño',
            'autor' => 'Erich Gamma',
            'categoria' => 'Programación',
            'precio_venta' => '210.00',
            'stock_venta' => 4,
            'stock_sala' => 2,
        ]);

        // Sin autenticación y roles no autorizados
        $this->postJson("/api/libros/{$libro->id}/existencias", ['cantidad_venta' => 2])
            ->assertUnauthorized();

        Sanctum::actingAs(User::factory()->create());
        $this->postJson("/api/libros/{$libro->id}/existencias", ['cantidad_venta' => 2])
            ->assertForbidden();

        Sanctum::actingAs(User::factory()->cajero()->create());
        $this->postJson("/api/libros/{$libro->id}/existencias", ['cantidad_venta' => 2])
            ->assertForbidden();

        // Gerente: validaciones de entrada
        Sanctum::actingAs(User::factory()->gerente()->create());

        $this->postJson("/api/libros/{$libro->id}/existencias", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['cantidad_venta']);

        $this->postJson("/api/libros/{$libro->id}/existencias", [
            'cantidad_venta' => 0,
            'cantidad_sala' => 0,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['cantidad_venta']);

        $this->postJson("/api/libros/{$libro->id}/existencias", [
            'cantidad_venta' => -3,
            'cantidad_sala' => 1.5,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['cantidad_venta', 'cantidad_sala']);

        // Suma solo a venta
        $this->postJson("/api/libros/{$libro->id}/existencias", [
            'cantidad_venta' => 6,
        ])->assertOk()
            ->assertJsonPath('stock_venta', 10)
            ->assertJsonPath('stock_sala', 2)
            ->assertJsonPath('precio_venta', '210.00');

        // Suma solo a sala
        $this->postJson("/api/libros/{$libro->id}/existencias", [
            'cantidad_sala' => 3,
        ])->assertOk()
            ->assertJsonPath('stock_venta', 10)
            ->assertJsonPath('stock_sala', 5);

        // Suma a ambos simultáneamente
        $this->postJson("/api/libros/{$libro->id}/existencias", [
            'cantidad_venta' => 2,
            'cantidad_sala' => 1,
        ])->assertOk()
            ->assertJsonPath('stock_venta', 12)
            ->assertJsonPath('stock_sala', 6);

        // Rechaza superar el límite máximo acumulado
        $this->postJson("/api/libros/{$libro->id}/existencias", [
            'cantidad_venta' => 999999,
        ])->assertUnprocessable();

        $this->assertDatabaseHas('libros', [
            'id' => $libro->id,
            'stock_venta' => 12,
            'stock_sala' => 6,
        ]);
    }

    public function test_valida_formato_de_isbn_titulo_autor_y_limite_de_sinopsis(): void
    {
        Sanctum::actingAs(User::factory()->gerente()->create());

        // Rechaza ISBN inválido, título solo símbolos, autor con números y sinopsis > 2000
        $this->postJson('/api/libros', [
            'isbn' => 'NO-ES-ISBN',
            'titulo' => '---',
            'autor' => 'Juan Perez 123',
            'categoria' => 'Literatura',
            'descripcion' => str_repeat('a', 2001),
            'precio_venta' => '50.00',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['isbn', 'titulo', 'autor', 'descripcion']);

        // Rechaza autor con menos de 2 letras
        $this->postJson('/api/libros', [
            'isbn' => '978-99954-18-21-2',
            'titulo' => 'Libro Corto',
            'autor' => '...',
            'categoria' => 'Literatura',
            'precio_venta' => '50.00',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['autor']);

        // Acepta ISBN boliviano, título con números y múltiples autores con tildes/apóstrofe
        $this->postJson('/api/libros', [
            'isbn' => '978-99954-18-21-2',
            'titulo' => 'Bolivia 200 años: Historia',
            'autor' => "K'anchay Mamani, M. Suárez-Arana & O'Connor",
            'categoria' => 'Historia y Filosofía',
            'descripcion' => str_repeat('a', 2000),
            'precio_venta' => '120.00',
        ])->assertCreated();

        // Acepta ISBN-10 terminado en X
        $this->postJson('/api/libros', [
            'isbn' => '0-8044-2957-X',
            'titulo' => '1984',
            'autor' => 'George Orwell',
            'categoria' => 'Literatura',
            'precio_venta' => '80.00',
        ])->assertCreated();

        // Buscar portada rechaza ISBN inválido
        $this->getJson('/api/libros/buscar-portada?isbn=abc123')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['isbn']);

        // Registro público y pase visitante rechazan números en nombre y aceptan nombres bolivianos
        $this->postJson('/api/auth/register', [
            'nombre' => 'Carlos 123',
            'email' => 'invalido@patolandia.bo',
            'password' => 'Secreto123!',
            'password_confirmation' => 'Secreto123!',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['nombre']);

        $this->postJson('/api/auth/register', [
            'nombre' => "Ana María Torrez Vda. de K'anchay",
            'email' => 'valido@patolandia.bo',
            'password' => 'Secreto123!',
            'password_confirmation' => 'Secreto123!',
        ])->assertCreated();

        // Cargo solo números o muy corto se rechaza
        $this->postJson('/api/usuarios', [
            'nombre' => 'Luis Quispe',
            'email' => 'luis@patolandia.bo',
            'password' => 'Secreto123!',
            'rol' => 'cajero',
            'cargo' => '12345',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['cargo']);
    }

    public function test_busqueda_isbn_ignora_guiones_recorta_ean5_y_valida_unicidad_normalizada(): void
    {
        $libro = Libro::create([
            'isbn' => '978-0132350884',
            'titulo' => 'Código Limpio',
            'autor' => 'Robert C. Martin',
            'categoria' => 'Programación',
            'precio_venta' => '185.00',
            'stock_venta' => 5,
            'stock_sala' => 2,
        ]);

        // Búsqueda sin guiones y con suplemento EAN-5 (18 dígitos)
        $this->getJson('/api/catalogo?q=9780132350884')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $libro->id);

        $this->getJson('/api/catalogo?q=978013235088452999')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $libro->id);

        // Equivalencia ISBN-10 -> ISBN-13
        $this->getJson('/api/catalogo?q=0132350882')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $libro->id);

        $gerente = User::factory()->gerente()->create();
        Sanctum::actingAs($gerente);

        $this->getJson('/api/libros?q=9780132350884')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $libro->id);

        // Rechaza duplicado normalizado al crear
        $this->postJson('/api/libros', [
            'isbn' => '9780132350884',
            'titulo' => 'Duplicado sin guiones',
            'autor' => 'Robert C. Martin',
            'categoria' => 'Programación',
            'precio_venta' => '185.00',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['isbn']);

        // Permite actualizar el propio libro quitando o cambiando guiones
        $this->putJson("/api/libros/{$libro->id}", [
            'isbn' => '9780132350884',
        ])->assertOk()
            ->assertJsonPath('isbn', '9780132350884');

        // Rechaza chocar con otro libro existente al actualizar
        $otro = Libro::create([
            'isbn' => '978-0135957059',
            'titulo' => 'El Programador Pragmático',
            'autor' => 'David Thomas',
            'categoria' => 'Programación',
            'precio_venta' => '170.00',
            'stock_venta' => 3,
            'stock_sala' => 1,
        ]);

        $this->putJson("/api/libros/{$otro->id}", [
            'isbn' => '978-013-235088-4',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['isbn']);
    }

    public function test_buscar_ficha_externa_usa_google_books_fallback_open_library_y_permisos(): void
    {
        $cajero = User::factory()->cajero()->create();
        Sanctum::actingAs($cajero);
        $this->getJson('/api/libros/buscar-ficha?isbn=9780132350884')->assertForbidden();

        $gerente = User::factory()->gerente()->create();
        Sanctum::actingAs($gerente);

        $this->getJson('/api/libros/buscar-ficha?isbn=abc123')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['isbn']);

        // Caso 1: Google Books responde con ficha completa
        Http::fake([
            'www.googleapis.com/*' => Http::response([
                'items' => [
                    [
                        'volumeInfo' => [
                            'title' => 'Clean Code',
                            'subtitle' => 'A Handbook of Agile Software Craftsmanship',
                            'authors' => ['Robert C. Martin'],
                            'description' => '<p>Even bad code can function.</p>',
                            'imageLinks' => [
                                'thumbnail' => 'http://books.google.com/books/content?id=123&edge=curl',
                            ],
                        ],
                    ],
                ],
            ], 200),
            'openlibrary.org/*' => Http::response([], 200),
            'covers.openlibrary.org/*' => Http::response('', 404),
        ]);

        $this->getJson('/api/libros/buscar-ficha?isbn=978-0132350884')
            ->assertOk()
            ->assertJsonPath('encontrada', true)
            ->assertJsonPath('fuente', 'Google Books')
            ->assertJsonPath('titulo', 'Clean Code: A Handbook of Agile Software Craftsmanship')
            ->assertJsonPath('autor', 'Robert C. Martin')
            ->assertJsonPath('descripcion', 'Even bad code can function.')
            ->assertJsonPath('portada_url', 'https://books.google.com/books/content?id=123');

        // Caso 2: Google Books vacío -> fallback a Open Library
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake([
            'www.googleapis.com/*' => Http::response(['items' => []], 200),
            'openlibrary.org/*' => Http::response([
                'ISBN:9780135957059' => [
                    'title' => 'The Pragmatic Programmer',
                    'authors' => [
                        ['name' => 'David Thomas'],
                        ['name' => 'Andrew Hunt'],
                    ],
                    'excerpts' => [
                        ['text' => 'Guía esencial de desarrollo de software.'],
                    ],
                    'cover' => [
                        'large' => 'https://covers.openlibrary.org/b/id/999-L.jpg',
                    ],
                ],
            ], 200),
        ]);

        $this->getJson('/api/libros/buscar-ficha?isbn=9780135957059')
            ->assertOk()
            ->assertJsonPath('encontrada', true)
            ->assertJsonPath('fuente', 'Open Library')
            ->assertJsonPath('titulo', 'The Pragmatic Programmer')
            ->assertJsonPath('autor', 'David Thomas, Andrew Hunt')
            ->assertJsonPath('descripcion', 'Guía esencial de desarrollo de software.')
            ->assertJsonPath('portada_url', 'https://covers.openlibrary.org/b/id/999-L.jpg');
    }
}
