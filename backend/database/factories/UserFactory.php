<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * Contraseña en caché para agilizar factories en pruebas.
     */
    protected static ?string $password;

    /**
     * Define el estado por defecto del modelo User.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nombre' => fake('es_ES')->name(),
            'email' => fake()->unique()->safeEmail(),
            'password' => static::$password ??= Hash::make('password'),
            'rol' => 'invitado',
            'cargo' => null,
            'activo' => true,
        ];
    }

    public function gerente(): static
    {
        return $this->state(fn () => [
            'rol' => 'gerente',
            'cargo' => 'Gerente General',
        ]);
    }

    public function cajero(): static
    {
        return $this->state(fn () => [
            'rol' => 'cajero',
            'cargo' => 'Cajero de Turno',
        ]);
    }

    public function inactivo(): static
    {
        return $this->state(fn () => [
            'activo' => false,
        ]);
    }
}
