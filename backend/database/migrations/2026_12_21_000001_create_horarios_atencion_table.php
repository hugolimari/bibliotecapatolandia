<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('horarios_atencion', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('dia_semana')->unique(); // 1 = Lunes .. 7 = Domingo (ISO)
            $table->boolean('abierto')->default(true);
            $table->boolean('abierto_todo_el_dia')->default(true);
            $table->time('hora_apertura')->default('00:00:00');
            $table->time('hora_cierre')->default('23:59:59');
            $table->timestampsTz();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE horarios_atencion ADD CONSTRAINT chk_horarios_dia_semana CHECK (dia_semana BETWEEN 1 AND 7)');
            DB::statement('ALTER TABLE horarios_atencion ADD CONSTRAINT chk_horarios_rango CHECK (abierto = false OR abierto_todo_el_dia = true OR hora_cierre > hora_apertura)');
        }

        $ahora = now();
        $filas = [];
        for ($dia = 1; $dia <= 7; $dia++) {
            $filas[] = [
                'dia_semana' => $dia,
                'abierto' => true,
                'abierto_todo_el_dia' => true,
                'hora_apertura' => '00:00:00',
                'hora_cierre' => '23:59:59',
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ];
        }

        DB::table('horarios_atencion')->insert($filas);
    }

    public function down(): void
    {
        Schema::dropIfExists('horarios_atencion');
    }
};
