<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PrestamoSala extends Model
{
    protected $table = 'prestamos_sala';

    protected $fillable = [
        'codigo',
        'pase_lectura_id',
        'libro_id',
        'entregado_por',
        'recibido_por',
        'estado',
        'fecha_prestamo',
        'fecha_limite_devolucion',
        'fecha_devolucion',
        'observaciones',
    ];

    protected $appends = [
        'vencido',
    ];

    protected function casts(): array
    {
        return [
            'fecha_prestamo' => 'immutable_datetime',
            'fecha_limite_devolucion' => 'immutable_datetime',
            'fecha_devolucion' => 'immutable_datetime',
        ];
    }

    public function paseLectura(): BelongsTo
    {
        return $this->belongsTo(PaseLectura::class, 'pase_lectura_id');
    }

    public function libro(): BelongsTo
    {
        return $this->belongsTo(Libro::class, 'libro_id');
    }

    public function entregador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'entregado_por');
    }

    public function receptor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recibido_por');
    }

    public function getVencidoAttribute(): bool
    {
        if ($this->estado !== 'prestado' || $this->fecha_limite_devolucion === null) {
            return false;
        }

        return CarbonImmutable::now()->greaterThan($this->fecha_limite_devolucion);
    }
}
