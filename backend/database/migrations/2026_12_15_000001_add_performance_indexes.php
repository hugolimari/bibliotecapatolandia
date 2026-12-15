<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cajas', function (Blueprint $table): void {
            $table->index('fecha_apertura', 'idx_cajas_fecha_apertura');
        });

        Schema::table('ventas', function (Blueprint $table): void {
            $table->index('cajero_id', 'idx_ventas_cajero_id');
            $table->index('caja_id', 'idx_ventas_caja_id');
        });

        Schema::table('detalle_ventas', function (Blueprint $table): void {
            $table->index('venta_id', 'idx_detalle_ventas_venta_id');
            $table->index('libro_id', 'idx_detalle_ventas_libro_id');
        });

        Schema::table('movimientos_caja', function (Blueprint $table): void {
            $table->index('caja_id', 'idx_movimientos_caja_caja_id');
        });

        Schema::table('pases_lectura', function (Blueprint $table): void {
            $table->index(['estado', 'fecha_fin_vigencia'], 'idx_pases_lectura_estado_fin');
        });
    }

    public function down(): void
    {
        Schema::table('pases_lectura', function (Blueprint $table): void {
            $table->dropIndex('idx_pases_lectura_estado_fin');
        });

        Schema::table('movimientos_caja', function (Blueprint $table): void {
            $table->dropIndex('idx_movimientos_caja_caja_id');
        });

        Schema::table('detalle_ventas', function (Blueprint $table): void {
            $table->dropIndex('idx_detalle_ventas_venta_id');
            $table->dropIndex('idx_detalle_ventas_libro_id');
        });

        Schema::table('ventas', function (Blueprint $table): void {
            $table->dropIndex('idx_ventas_cajero_id');
            $table->dropIndex('idx_ventas_caja_id');
        });

        Schema::table('cajas', function (Blueprint $table): void {
            $table->dropIndex('idx_cajas_fecha_apertura');
        });
    }
};
