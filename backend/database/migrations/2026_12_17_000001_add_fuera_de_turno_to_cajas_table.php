<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cajas', function (Blueprint $table): void {
            $table->boolean('fuera_de_turno')->default(false)->after('abierta');
            $table->string('observacion_apertura', 255)->nullable()->after('fuera_de_turno');
        });
    }

    public function down(): void
    {
        Schema::table('cajas', function (Blueprint $table): void {
            $table->dropColumn(['fuera_de_turno', 'observacion_apertura']);
        });
    }
};
