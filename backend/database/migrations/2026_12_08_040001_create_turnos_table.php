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
        Schema::create('turnos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empleado_id')->constrained('users')->cascadeOnDelete();
            $table->date('fecha');
            $table->time('hora_inicio');
            $table->time('hora_fin');
            $table->text('observaciones')->nullable();

            $table->index(['empleado_id', 'fecha'], 'idx_turnos_empleado_fecha');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE turnos ADD CONSTRAINT chk_turnos_horario CHECK (hora_fin > hora_inicio)');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('turnos');
    }
};
