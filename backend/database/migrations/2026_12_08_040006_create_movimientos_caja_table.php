<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('movimientos_caja', function (Blueprint $table) {
            $table->id();
            $table->foreignId('caja_id')->constrained('cajas');
            $table->string('tipo_movimiento', 20);
            $table->string('origen_tipo', 30);
            $table->unsignedBigInteger('origen_id')->nullable();
            $table->decimal('monto', 10, 2);
            $table->string('metodo_pago', 30)->default('efectivo');
            $table->string('descripcion', 255)->nullable();
            $table->timestampTz('created_at');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE movimientos_caja ADD CONSTRAINT chk_movimientos_caja_tipo CHECK (tipo_movimiento IN ('ingreso', 'egreso'))");
            DB::statement("ALTER TABLE movimientos_caja ADD CONSTRAINT chk_movimientos_caja_origen CHECK (origen_tipo IN ('venta', 'pase_lectura', 'ajuste'))");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('movimientos_caja');
    }
};
