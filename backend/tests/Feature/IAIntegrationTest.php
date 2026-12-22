<?php

namespace Tests\Feature;

use App\Models\Libro;
use App\Models\PrediccionDemanda;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class IAIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_predicciones_estan_restringidas_a_gerente(): void
    {
        $this->getJson('/api/ia/predicciones')->assertUnauthorized();
        $this->postJson('/api/ia/predicciones/generar', [])->assertUnauthorized();

        foreach ([User::factory()->create(), User::factory()->cajero()->create()] as $usuario) {
            Sanctum::actingAs($usuario);

            $this->getJson('/api/ia/predicciones')->assertForbidden();
            $this->postJson('/api/ia/predicciones/generar', ['periodo_objetivo' => '2027-01'])->assertForbidden();
        }
    }

    public function test_gerente_genera_y_actualiza_predicciones_con_upsert_idempotente(): void
    {
        $gerente = User::factory()->gerente()->create();

        $libro1 = Libro::create([
            'isbn' => '978-0132350884',
            'titulo' => 'Código Limpio',
            'autor' => 'Robert C. Martin',
            'categoria' => 'Programación',
            'precio_venta' => '120.00',
            'stock_venta' => 10,
            'stock_sala' => 2,
        ]);

        $libro2 = Libro::create([
            'isbn' => '978-8437604947',
            'titulo' => 'Pedro Páramo',
            'autor' => 'Juan Rulfo',
            'categoria' => 'Literatura',
            'precio_venta' => '80.00',
            'stock_venta' => 6,
            'stock_sala' => 3,
        ]);

        Http::fakeSequence('http://127.0.0.1:8001/predict')
            ->push([
                ['libro_id' => $libro1->id, 'periodo' => '2027-01', 'demanda_estimada' => 14, 'confianza' => 86.5],
                ['libro_id' => $libro2->id, 'periodo' => '2027-01', 'demanda_estimada' => 7, 'confianza' => 74.25],
            ], 200)
            ->push([
                ['libro_id' => $libro1->id, 'periodo' => '2027-01', 'demanda_estimada' => 18, 'confianza' => 91.0],
                ['libro_id' => $libro2->id, 'periodo' => '2027-01', 'demanda_estimada' => 9, 'confianza' => 79.5],
            ], 200);

        Sanctum::actingAs($gerente);

        $this->postJson('/api/ia/predicciones/generar', [
            'periodo_objetivo' => '2027-01',
        ])->assertOk()
            ->assertJsonCount(2)
            ->assertJsonPath('0.libro_id', $libro1->id)
            ->assertJsonPath('0.demanda_estimada', 14)
            ->assertJsonPath('0.confianza', '86.50');

        $this->assertDatabaseCount('predicciones_demanda', 2);

        // Segunda ejecución para el mismo periodo debe hacer upsert sin duplicados
        $this->postJson('/api/ia/predicciones/generar', [
            'periodo_objetivo' => '2027-01',
        ])->assertOk()
            ->assertJsonCount(2)
            ->assertJsonPath('0.libro_id', $libro1->id)
            ->assertJsonPath('0.demanda_estimada', 18)
            ->assertJsonPath('0.confianza', '91.00');

        $this->assertDatabaseCount('predicciones_demanda', 2);
        $this->assertSame(18, PrediccionDemanda::query()->where('libro_id', $libro1->id)->firstOrFail()->demanda_estimada);

        $this->getJson('/api/ia/predicciones?periodo=2027-01')
            ->assertOk()
            ->assertJsonCount(2);

        Http::assertSent(function (HttpClientRequest $request): bool {
            return $request->url() === 'http://127.0.0.1:8001/predict'
                && $request['periodo_objetivo'] === '2027-01';
        });
    }

    public function test_validacion_periodo_y_manejo_error_fastapi_en_predicciones(): void
    {
        $gerente = User::factory()->gerente()->create();
        Sanctum::actingAs($gerente);

        $this->postJson('/api/ia/predicciones/generar', [
            'periodo_objetivo' => '2027-13',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['periodo_objetivo']);

        Http::fake([
            'http://127.0.0.1:8001/predict' => Http::response(['detail' => 'Error interno'], 500),
        ]);

        $this->postJson('/api/ia/predicciones/generar', [
            'periodo_objetivo' => '2027-02',
        ])->assertStatus(502);
    }

    public function test_chat_publico_envia_tarifas_configuradas_a_fastapi(): void
    {
        Http::fake([
            'http://127.0.0.1:8001/chat' => Http::response([
                'respuesta' => 'Tenemos Código Limpio a 120.00 Bs (venta: 5, sala: 2). Pase por hora: 10.00 Bs.',
                'libros_recomendados' => [
                    [
                        'id' => 1,
                        'titulo' => 'Código Limpio',
                        'autor' => 'Robert C. Martin',
                        'precio_venta' => '120.00',
                        'stock_venta' => 5,
                        'stock_sala' => 2,
                    ],
                ],
            ], 200),
        ]);

        $this->postJson('/api/ia/chat', [
            'mensaje' => '   ',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['mensaje']);

        $this->postJson('/api/ia/chat', [
            'mensaje' => '¿Tienen libros de programación y cuánto cuesta el pase por hora?',
        ])->assertOk()
            ->assertJsonPath('libros_recomendados.0.titulo', 'Código Limpio')
            ->assertJsonPath('libros_recomendados.0.precio_venta', '120.00');

        Http::assertSent(function (HttpClientRequest $request): bool {
            return $request->url() === 'http://127.0.0.1:8001/chat'
                && $request['mensaje'] === '¿Tienen libros de programación y cuánto cuesta el pase por hora?'
                && $request['tarifas']['por_hora'] === config('tarifas.por_hora')
                && $request['tarifas']['por_dia'] === config('tarifas.por_dia')
                && $request['tarifas']['mensual'] === config('tarifas.mensual');
        });
    }

    public function test_chat_publico_reenvia_contexto_opcional_y_devuelve_sugerencias(): void
    {
        Http::fake([
            'http://127.0.0.1:8001/chat' => Http::response([
                'respuesta' => 'De los títulos anteriores, el más económico es "Desarrollo Web Moderno" a 155.00 Bs.',
                'libros_recomendados' => [
                    [
                        'id' => 3,
                        'titulo' => 'Desarrollo Web Moderno',
                        'autor' => 'Carlos Morales',
                        'precio_venta' => '155.00',
                        'stock_venta' => 18,
                        'stock_sala' => 5,
                    ],
                ],
                'sugerencias' => ['Solo disponibles en sala', 'Háblame del primero'],
                'contexto' => [
                    'ultimos_libro_ids' => [3],
                    'ultima_categoria' => 'Programación',
                    'ultima_intencion' => 'seguimiento',
                    'ultima_modalidad' => null,
                ],
            ], 200),
        ]);

        $contexto = [
            'ultimos_libro_ids' => [1, 2, 3],
            'ultima_categoria' => 'Programación',
            'ultima_intencion' => 'busqueda_catalogo',
            'ultima_modalidad' => null,
        ];

        $this->postJson('/api/ia/chat', [
            'mensaje' => '¿Cuál es el más barato?',
            'contexto' => $contexto,
        ])->assertOk()
            ->assertJsonPath('libros_recomendados.0.id', 3)
            ->assertJsonPath('sugerencias.0', 'Solo disponibles en sala')
            ->assertJsonPath('contexto.ultimos_libro_ids.0', 3);

        Http::assertSent(function (HttpClientRequest $request): bool {
            $data = $request->data();

            return $request->url() === 'http://127.0.0.1:8001/chat'
                && ($data['mensaje'] ?? null) === '¿Cuál es el más barato?'
                && ($data['contexto']['ultimos_libro_ids'] ?? null) === [1, 2, 3]
                && ($data['contexto']['ultima_categoria'] ?? null) === 'Programación'
                && ($data['contexto']['ultima_intencion'] ?? null) === 'busqueda_catalogo';
        });
    }

    public function test_chat_devuelve_502_si_fastapi_no_responde(): void
    {
        Http::fake(function (): never {
            throw new ConnectionException('Connection refused');
        });

        $this->postJson('/api/ia/chat', [
            'mensaje' => 'Hola, busco novelas',
        ])->assertStatus(502);
    }

    public function test_envia_header_x_internal_token_a_fastapi_si_esta_configurado(): void
    {
        config(['services.fastapi.internal_token' => 'secreto-interno-123']);

        Http::fake([
            'http://127.0.0.1:8001/chat' => Http::response([
                'respuesta' => 'Respuesta de prueba.',
                'libros_recomendados' => [],
            ], 200),
        ]);

        $this->postJson('/api/ia/chat', [
            'mensaje' => 'Hola',
        ])->assertOk();

        Http::assertSent(function (HttpClientRequest $request): bool {
            return $request->hasHeader('X-Internal-Token', 'secreto-interno-123');
        });
    }

    public function test_seeder_predicciones_genera_periodos_y_fechas_variadas_hasta_hoy(): void
    {
        Libro::create([
            'isbn' => '978-0132350884',
            'titulo' => 'Código Limpio',
            'autor' => 'Robert C. Martin',
            'categoria' => 'Programación',
            'precio_venta' => '120.00',
            'stock_venta' => 10,
            'stock_sala' => 2,
        ]);

        Libro::create([
            'isbn' => '978-8437604947',
            'titulo' => 'Pedro Páramo',
            'autor' => 'Juan Rulfo',
            'categoria' => 'Literatura',
            'precio_venta' => '80.00',
            'stock_venta' => 6,
            'stock_sala' => 3,
        ]);

        $this->seed(\Database\Seeders\PrediccionesDemandaSeeder::class);

        $registros = PrediccionDemanda::query()->get();
        $this->assertCount(8, $registros);

        $periodosDistintos = $registros->pluck('periodo')->unique();
        $this->assertCount(4, $periodosDistintos);

        $fechasGeneradasDistintas = $registros
            ->map(fn (PrediccionDemanda $p) => $p->generado_en->format('Y-m-d H:i'))
            ->unique();
        $this->assertGreaterThan(1, $fechasGeneradasDistintas->count());

        $ahora = \Carbon\CarbonImmutable::now();
        foreach ($registros as $registro) {
            $this->assertTrue($registro->generado_en->lessThanOrEqualTo($ahora));
        }
    }

    public function test_predicciones_incluyen_metricas_enriquecidas_y_chat_reenvia_historial(): void
    {
        $gerente = User::factory()->gerente()->create();
        $libro = Libro::create([
            'isbn' => '978-0132350884',
            'titulo' => 'Código Limpio',
            'autor' => 'Robert C. Martin',
            'categoria' => 'Programación',
            'precio_venta' => '120.00',
            'stock_venta' => 4,
            'stock_sala' => 2,
        ]);

        PrediccionDemanda::create([
            'libro_id' => $libro->id,
            'periodo' => '2027-01',
            'demanda_estimada' => 12,
            'confianza' => '82.00',
            'generado_en' => now(),
        ]);

        Sanctum::actingAs($gerente);
        $this->getJson('/api/ia/predicciones?periodo=2027-01')
            ->assertOk()
            ->assertJsonStructure([
                '*' => [
                    'id',
                    'libro_id',
                    'periodo',
                    'demanda_estimada',
                    'confianza',
                    'rango_bajo',
                    'rango_alto',
                    'dias_cobertura',
                    'cantidad_sugerida_compra',
                    'riesgo_quiebre',
                    'explicacion',
                ],
            ]);

        Http::fake([
            'http://127.0.0.1:8001/chat' => Http::response([
                'respuesta' => 'Respuesta contextual.',
                'libros_recomendados' => [],
                'sugerencias' => [],
                'contexto' => null,
            ], 200),
        ]);

        $this->postJson('/api/ia/chat', [
            'mensaje' => '¿Y el segundo cuánto cuesta?',
            'historial' => [
                ['emisor' => 'usuario', 'texto' => 'Libros de programación'],
                ['emisor' => 'bot', 'texto' => 'Tengo dos títulos disponibles.'],
            ],
        ])->assertOk();

        Http::assertSent(fn (HttpClientRequest $req): bool => isset($req['historial']) && count($req['historial']) === 2);
    }

    public function test_nuevos_endpoints_ia_y_control_de_acceso_gerente(): void
    {
        Http::fake([
            'http://127.0.0.1:8001/recommendations/together' => Http::response([
                [
                    'id' => 2,
                    'titulo' => 'El Programador Pragmático',
                    'autor' => 'David Thomas',
                    'precio_venta' => '170.00',
                    'stock_venta' => 5,
                    'stock_sala' => 2,
                    'origen' => 'co_compra',
                    'motivo' => 'Comprado junto 2 veces',
                ],
            ], 200),
            'http://127.0.0.1:8001/insights/anomalias' => Http::response([
                'alertas' => [],
                'stock_muerto' => [],
                'afluencia_sala' => ['total_pases' => 0],
                'resumen' => ['total_alertas' => 0, 'total_stock_muerto' => 0, 'cajas_analizadas' => 0],
            ], 200),
            'http://127.0.0.1:8001/insights/copiloto' => Http::response([
                'respuesta' => 'Resumen de prueba.',
                'metricas' => [],
                'sugerencias' => [],
            ], 200),
            'http://127.0.0.1:8001/libros/sugerir' => Http::response([
                'categoria_sugerida' => 'Programación',
                'confianza_categoria' => 91.5,
                'precio_sugerido' => '180.00',
            ], 200),
        ]);

        // Recomendaciones públicas funcionan sin token
        $this->postJson('/api/ia/recomendaciones', [
            'libro_ids' => [1],
            'limit' => 3,
        ])->assertOk()
            ->assertJsonPath('0.origen', 'co_compra');

        // Endpoints ejecutivos bloqueados para no-gerente
        $cajero = User::factory()->cajero()->create();
        Sanctum::actingAs($cajero);

        $this->getJson('/api/ia/anomalias')->assertForbidden();
        $this->postJson('/api/ia/copiloto', ['pregunta' => 'Resumen'])->assertForbidden();
        $this->postJson('/api/ia/sugerir-libro', ['titulo' => 'Arquitectura Limpia'])->assertForbidden();

        // Gerente puede consultar todos
        $gerente = User::factory()->gerente()->create();
        Sanctum::actingAs($gerente);

        $this->getJson('/api/ia/anomalias')->assertOk()->assertJsonPath('resumen.total_alertas', 0);
        $this->postJson('/api/ia/copiloto', ['pregunta' => 'Resumen'])->assertOk()->assertJsonPath('respuesta', 'Resumen de prueba.');
        $this->postJson('/api/ia/sugerir-libro', ['titulo' => 'Arquitectura Limpia'])->assertOk()->assertJsonPath('categoria_sugerida', 'Programación');
    }
}
