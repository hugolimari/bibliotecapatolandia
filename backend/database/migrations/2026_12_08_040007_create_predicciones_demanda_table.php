<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('predicciones_demanda', function (Blueprint $table) {
            $table->id();
            $table->foreignId('libro_id')->constrained('libros');
            $table->string('periodo', 20);
            $table->integer('demanda_estimada');
            $table->decimal('confianza', 5, 2);
            $table->timestampTz('generado_en');

            $table->unique(['libro_id', 'periodo'], 'uq_predicciones_libro_periodo');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('predicciones_demanda');
    }
};
