<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Libro extends Model
{
    protected $table = 'libros';

    public $timestamps = false;

    protected $fillable = [
        'isbn',
        'titulo',
        'autor',
        'categoria',
        'descripcion',
        'portada_url',
        'precio_venta',
        'stock_venta',
        'stock_sala',
    ];

    protected function casts(): array
    {
        return [
            'precio_venta' => 'decimal:2',
            'stock_venta' => 'integer',
            'stock_sala' => 'integer',
        ];
    }

    public function detalleVentas(): HasMany
    {
        return $this->hasMany(DetalleVenta::class, 'libro_id');
    }

    public function prediccionesDemanda(): HasMany
    {
        return $this->hasMany(PrediccionDemanda::class, 'libro_id');
    }
}
