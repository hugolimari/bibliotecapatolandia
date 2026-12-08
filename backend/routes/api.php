<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CajaController;
use App\Http\Controllers\Api\CatalogoController;
use App\Http\Controllers\Api\LibroController;
use App\Http\Controllers\Api\PaseLecturaController;
use App\Http\Controllers\Api\TurnoController;
use App\Http\Controllers\Api\UsuarioController;
use App\Http\Controllers\Api\VentaController;
use Illuminate\Support\Facades\Route;

// Autenticación pública
Route::prefix('auth')->group(function (): void {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);
});

// Catálogo público de libros
Route::get('/catalogo', [CatalogoController::class, 'index']);
Route::get('/catalogo/{libro}', [CatalogoController::class, 'show']);

// Rutas protegidas por Sanctum
Route::middleware('auth:sanctum')->group(function (): void {
    Route::prefix('auth')->middleware('rol:gerente,cajero,invitado')->group(function (): void {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/me', [AuthController::class, 'me']);
    });

    // Turnos propios y módulo de caja para personal operativo
    Route::middleware('rol:gerente,cajero')->group(function (): void {
        Route::get('/turnos/mis-turnos', [TurnoController::class, 'misTurnos']);

        Route::prefix('cajas')->group(function (): void {
            Route::get('/actual', [CajaController::class, 'actual']);
            Route::post('/abrir', [CajaController::class, 'abrir']);
            Route::post('/{caja}/cerrar', [CajaController::class, 'cerrar']);
            Route::get('/{caja}/movimientos', [CajaController::class, 'movimientos']);
            Route::post('/{caja}/movimientos', [CajaController::class, 'registrarMovimiento']);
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
    });

    // Administración exclusiva de gerencia
    Route::middleware('rol:gerente')->group(function (): void {
        Route::apiResource('usuarios', UsuarioController::class);
        Route::apiResource('turnos', TurnoController::class);
        Route::apiResource('libros', LibroController::class);
    });
});
