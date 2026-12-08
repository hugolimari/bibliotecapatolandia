<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaseLectura extends Model
{
    protected $table = 'pases_lectura';

    public $timestamps = false;

    protected $fillable = [
        'codigo',
        'usuario_id',
        'nombre_visitante',
        'tipo',
        'tarifa',
        'estado',
        'minutos_totales',
        'minutos_consumidos',
        'fecha_inicio_vigencia',
        'fecha_fin_vigencia',
        'ultima_entrada_at',
    ];

    protected function casts(): array
    {
        return [
            'tarifa' => 'decimal:2',
            'minutos_totales' => 'integer',
            'minutos_consumidos' => 'integer',
            'fecha_inicio_vigencia' => 'immutable_datetime',
            'fecha_fin_vigencia' => 'immutable_datetime',
            'ultima_entrada_at' => 'immutable_datetime',
        ];
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }
}
