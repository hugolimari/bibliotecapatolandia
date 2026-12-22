<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CajaController;
use App\Http\Controllers\Api\CatalogoController;
use App\Http\Controllers\Api\HorarioAtencionController;
use App\Http\Controllers\Api\IAController;
use App\Http\Controllers\Api\LibroController;
use App\Http\Controllers\Api\PaseLecturaController;
use App\Http\Controllers\Api\PrestamoSalaController;
use App\Http\Controllers\Api\ReporteController;
use App\Http\Controllers\Api\TurnoController;
use App\Http\Controllers\Api\UsuarioController;
use App\Http\Controllers\Api\VentaController;
use Illuminate\Support\Facades\Route;

// Autenticación pública
Route::prefix('auth')->group(function (): void {
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:5,1');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
});

// Catálogo público de libros y chatbot recomendador
Route::get('/catalogo', [CatalogoController::class, 'index']);
Route::get('/catalogo/{libro}', [CatalogoController::class, 'show'])->whereNumber('libro');
Route::get('/horarios', [HorarioAtencionController::class, 'index']);
Route::post('/ia/chat', [IAController::class, 'chat'])->middleware('throttle:30,1');
Route::post('/ia/recomendaciones', [IAController::class, 'recomendaciones'])->middleware('throttle:60,1');

// Rutas protegidas por Sanctum
Route::middleware('auth:sanctum')->group(function (): void {
    // Permite que incluso un usuario recién desactivado revoque su propio token
    Route::post('/auth/logout', [AuthController::class, 'logout']);

    Route::prefix('auth')->middleware('rol:gerente,cajero,invitado')->group(function (): void {
        Route::get('/me', [AuthController::class, 'me']);
    });

    // Turnos propios y módulo de caja para personal operativo
    Route::middleware('rol:gerente,cajero')->group(function (): void {
        Route::get('/turnos/mis-turnos', [TurnoController::class, 'misTurnos']);

        Route::prefix('cajas')->group(function (): void {
            Route::get('/actual', [CajaController::class, 'actual']);
            Route::post('/abrir', [CajaController::class, 'abrir']);
            Route::post('/{caja}/cerrar', [CajaController::class, 'cerrar'])->whereNumber('caja');
            Route::get('/{caja}/movimientos', [CajaController::class, 'movimientos'])->whereNumber('caja');
            Route::post('/{caja}/movimientos', [CajaController::class, 'registrarMovimiento'])->whereNumber('caja');
        });

        Route::prefix('ventas')->group(function (): void {
            Route::get('/', [VentaController::class, 'index']);
            Route::post('/', [VentaController::class, 'store']);
        });

        Route::prefix('pases')->group(function (): void {
            Route::get('/', [PaseLecturaController::class, 'index']);
            Route::post('/', [PaseLecturaController::class, 'store']);
            Route::get('/{codigo}', [PaseLecturaController::class, 'show']);
            Route::post('/{codigo}/validar-ingreso', [PaseLecturaController::class, 'validarIngreso']);
            Route::post('/{codigo}/pausar', [PaseLecturaController::class, 'pausar']);
            Route::post('/{codigo}/cancelar', [PaseLecturaController::class, 'cancelar'])
                ->middleware('rol:gerente');
        });

        Route::prefix('prestamos-sala')->group(function (): void {
            Route::get('/', [PrestamoSalaController::class, 'index']);
            Route::post('/', [PrestamoSalaController::class, 'store']);
            Route::get('/{codigo}', [PrestamoSalaController::class, 'show']);
            Route::post('/{codigo}/devolver', [PrestamoSalaController::class, 'devolver']);
        });
    });

    // Administración exclusiva de gerencia
    Route::middleware('rol:gerente')->group(function (): void {
        Route::apiResource('usuarios', UsuarioController::class)->whereNumber('usuario');
        Route::apiResource('turnos', TurnoController::class)->whereNumber('turno');
        Route::put('/horarios', [HorarioAtencionController::class, 'update']);
        Route::get('/libros/buscar-portada', [LibroController::class, 'buscarPortada'])
            ->middleware('throttle:20,1');
        Route::get('/libros/buscar-ficha', [LibroController::class, 'buscarFicha'])
            ->middleware('throttle:20,1');
        Route::post('/libros/{libro}/existencias', [LibroController::class, 'agregarExistencias'])
            ->whereNumber('libro');
        Route::apiResource('libros', LibroController::class)->whereNumber('libro');

        Route::prefix('reportes')->group(function (): void {
            Route::get('/ventas', [ReporteController::class, 'ventas']);
            Route::get('/inventario', [ReporteController::class, 'inventario']);
            Route::get('/caja', [ReporteController::class, 'caja']);
        });

        Route::prefix('ia')->group(function (): void {
            Route::get('/predicciones', [IAController::class, 'predicciones']);
            Route::post('/predicciones/generar', [IAController::class, 'generarPredicciones'])
                ->middleware('throttle:6,1');
            Route::get('/anomalias', [IAController::class, 'anomalias']);
            Route::post('/copiloto', [IAController::class, 'copiloto'])
                ->middleware('throttle:20,1');
            Route::post('/sugerir-libro', [IAController::class, 'sugerirLibro'])
                ->middleware('throttle:20,1');
        });
    });
});
