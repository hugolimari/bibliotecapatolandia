<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * Atributos asignables en masa.
     *
     * @var list<string>
     */
    protected $fillable = [
        'nombre',
        'email',
        'password',
        'rol',
        'cargo',
        'activo',
    ];

    /**
     * Atributos ocultos en serialización JSON.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
    ];

    /**
     * Conversiones de tipo de atributos.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'activo' => 'boolean',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function turnos(): HasMany
    {
        return $this->hasMany(Turno::class, 'empleado_id');
    }

    public function cajas(): HasMany
    {
        return $this->hasMany(Caja::class, 'empleado_id');
    }

    public function ventasRealizadas(): HasMany
    {
        return $this->hasMany(Venta::class, 'cajero_id');
    }

    public function compras(): HasMany
    {
        return $this->hasMany(Venta::class, 'cliente_id');
    }

    public function pasesLectura(): HasMany
    {
        return $this->hasMany(PaseLectura::class, 'usuario_id');
    }
}
