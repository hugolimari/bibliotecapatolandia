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
        Schema::create('cajas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empleado_id')->constrained('users');
            $table->timestampTz('fecha_apertura');
            $table->timestampTz('fecha_cierre')->nullable();
            $table->decimal('monto_inicial', 10, 2);
            $table->decimal('monto_esperado', 10, 2)->nullable();
            $table->decimal('monto_final_declarado', 10, 2)->nullable();
            $table->boolean('abierta')->default(true);
        });

        DB::statement('CREATE UNIQUE INDEX uq_cajas_empleado_abierta ON cajas (empleado_id) WHERE abierta = true');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('cajas');
    }
};
