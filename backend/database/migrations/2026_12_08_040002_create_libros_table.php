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
        Schema::create('libros', function (Blueprint $table) {
            $table->id();
            $table->string('isbn', 30)->unique();
            $table->string('titulo', 200);
            $table->string('autor', 150);
            $table->string('categoria', 100)->index();
            $table->text('descripcion')->nullable();
            $table->decimal('precio_venta', 10, 2);
            $table->integer('stock_venta')->default(0);
            $table->integer('stock_sala')->default(0);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE libros ADD CONSTRAINT chk_libros_precio_venta CHECK (precio_venta >= 0)');
            DB::statement('ALTER TABLE libros ADD CONSTRAINT chk_libros_stock_venta CHECK (stock_venta >= 0)');
            DB::statement('ALTER TABLE libros ADD CONSTRAINT chk_libros_stock_sala CHECK (stock_sala >= 0)');
            DB::statement('CREATE INDEX idx_libros_titulo_lower ON libros (LOWER(titulo))');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('libros');
    }
};
