<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prestamos_sala', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 40)->unique();
            $table->foreignId('pase_lectura_id')->constrained('pases_lectura')->restrictOnDelete();
            $table->foreignId('libro_id')->constrained('libros')->restrictOnDelete();
            $table->foreignId('entregado_por')->constrained('users')->restrictOnDelete();
            $table->foreignId('recibido_por')->nullable()->constrained('users')->nullOnDelete();
            $table->string('estado', 20)->default('prestado');
            $table->timestampTz('fecha_prestamo');
            $table->timestampTz('fecha_limite_devolucion');
            $table->timestampTz('fecha_devolucion')->nullable();
            $table->string('observaciones', 255)->nullable();
            $table->timestampsTz();

            $table->index(['estado', 'fecha_limite_devolucion'], 'idx_prestamos_estado_limite');
            $table->index(['pase_lectura_id', 'estado'], 'idx_prestamos_pase_estado');
            $table->index(['libro_id', 'estado'], 'idx_prestamos_libro_estado');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE prestamos_sala ADD CONSTRAINT chk_prestamos_sala_estado CHECK (estado IN ('prestado', 'devuelto'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('prestamos_sala');
    }
};
