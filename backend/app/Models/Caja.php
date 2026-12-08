<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Caja extends Model
{
    protected $table = 'cajas';

    public $timestamps = false;

    protected $fillable = [
        'empleado_id',
        'fecha_apertura',
        'fecha_cierre',
        'monto_inicial',
        'monto_esperado',
        'monto_final_declarado',
        'abierta',
    ];

    protected function casts(): array
    {
        return [
            'fecha_apertura' => 'immutable_datetime',
            'fecha_cierre' => 'immutable_datetime',
            'monto_inicial' => 'decimal:2',
            'monto_esperado' => 'decimal:2',
            'monto_final_declarado' => 'decimal:2',
            'abierta' => 'boolean',
        ];
    }

    public function empleado(): BelongsTo
    {
        return $this->belongsTo(User::class, 'empleado_id');
    }

    public function ventas(): HasMany
    {
        return $this->hasMany(Venta::class, 'caja_id');
    }

    public function movimientos(): HasMany
    {
        return $this->hasMany(MovimientoCaja::class, 'caja_id');
    }
}
