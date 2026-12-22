<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HorarioAtencion extends Model
{
    public const NOMBRES_DIAS = [
        1 => 'Lunes',
        2 => 'Martes',
        3 => 'Miércoles',
        4 => 'Jueves',
        5 => 'Viernes',
        6 => 'Sábado',
        7 => 'Domingo',
    ];

    protected $table = 'horarios_atencion';

    protected $fillable = [
        'dia_semana',
        'abierto',
        'abierto_todo_el_dia',
        'hora_apertura',
        'hora_cierre',
    ];

    protected $appends = [
        'nombre_dia',
    ];

    protected function casts(): array
    {
        return [
            'dia_semana' => 'integer',
            'abierto' => 'boolean',
            'abierto_todo_el_dia' => 'boolean',
        ];
    }

    public function getNombreDiaAttribute(): string
    {
        return self::NOMBRES_DIAS[(int) $this->dia_semana] ?? "Día {$this->dia_semana}";
    }

    public function horaCierreEfectiva(): string
    {
        return $this->abierto_todo_el_dia ? '23:59:59' : (string) $this->hora_cierre;
    }

    public function horaAperturaEfectiva(): string
    {
        return $this->abierto_todo_el_dia ? '00:00:00' : (string) $this->hora_apertura;
    }
}
