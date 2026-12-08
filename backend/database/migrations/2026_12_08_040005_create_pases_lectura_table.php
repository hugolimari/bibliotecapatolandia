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
        Schema::create('pases_lectura', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 40)->unique();
            $table->foreignId('usuario_id')->nullable()->constrained('users');
            $table->string('nombre_visitante', 120)->nullable();
            $table->string('tipo', 20);
            $table->decimal('tarifa', 10, 2);
            $table->string('estado', 20);
            $table->integer('minutos_totales')->nullable();
            $table->integer('minutos_consumidos')->default(0);
            $table->timestampTz('fecha_inicio_vigencia')->nullable();
            $table->timestampTz('fecha_fin_vigencia')->nullable();
            $table->timestampTz('ultima_entrada_at')->nullable();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE pases_lectura ADD CONSTRAINT chk_pases_lectura_tipo CHECK (tipo IN ('por_hora', 'por_dia', 'mensual'))");
            DB::statement("ALTER TABLE pases_lectura ADD CONSTRAINT chk_pases_lectura_estado CHECK (estado IN ('emitido', 'activo', 'pausado', 'cancelado', 'expirado'))");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pases_lectura');
    }
};
