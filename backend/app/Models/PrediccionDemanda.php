<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PrediccionDemanda extends Model
{
    protected $table = 'predicciones_demanda';

    public $timestamps = false;

    protected $fillable = [
        'libro_id',
        'periodo',
        'demanda_estimada',
        'confianza',
        'generado_en',
    ];

    protected function casts(): array
    {
        return [
            'demanda_estimada' => 'integer',
            'confianza' => 'decimal:2',
            'generado_en' => 'immutable_datetime',
        ];
    }

    public function libro(): BelongsTo
    {
        return $this->belongsTo(Libro::class, 'libro_id');
    }
}
