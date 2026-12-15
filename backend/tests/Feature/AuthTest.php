<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_registro_publico_fuerza_rol_invitado_y_devuelve_token(): void
    {
        $response = $this->postJson('/api/auth/register', [
            'nombre' => 'Nuevo Lector',
            'email' => 'lector@ejemplo.bo',
            'password' => 'secreto123',
            'password_confirmation' => 'secreto123',
            'rol' => 'gerente', // Debe ser ignorado por el servidor
        ]);

        $response->assertCreated()
            ->assertJsonStructure(['token', 'user' => ['id', 'nombre', 'email', 'rol', 'activo']])
            ->assertJsonPath('user.rol', 'invitado')
            ->assertJsonPath('user.activo', true);

        $this->assertDatabaseHas('users', [
            'email' => 'lector@ejemplo.bo',
            'rol' => 'invitado',
        ]);
    }

    public function test_login_exitoso_devuelve_token_y_me_retorna_usuario(): void
    {
        $user = User::factory()->cajero()->create([
            'email' => 'cajero@patolandia.bo',
            'password' => 'Cajero123!',
        ]);

        $login = $this->postJson('/api/auth/login', [
            'email' => 'cajero@patolandia.bo',
            'password' => 'Cajero123!',
        ]);

        $login->assertOk()
            ->assertJsonStructure(['token', 'user' => ['id', 'nombre', 'email', 'rol']])
            ->assertJsonPath('user.id', $user->id);

        $token = $login->json('token');

        $this->withToken($token)
            ->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('email', 'cajero@patolandia.bo')
            ->assertJsonPath('rol', 'cajero');
    }

    public function test_login_rechaza_credenciales_invalidas_y_usuarios_inactivos(): void
    {
        User::factory()->inactivo()->create([
            'email' => 'inactivo@patolandia.bo',
            'password' => 'Clave1234!',
        ]);

        $this->postJson('/api/auth/login', [
            'email' => 'inactivo@patolandia.bo',
            'password' => 'Incorrecta',
        ])->assertUnauthorized();

        $this->postJson('/api/auth/login', [
            'email' => 'inactivo@patolandia.bo',
            'password' => 'Clave1234!',
        ])->assertForbidden();
    }

    public function test_logout_revoca_el_token_actual(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('test_token')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/auth/logout')
            ->assertOk();

        $this->assertDatabaseCount('personal_access_tokens', 0);

        $this->app['auth']->forgetGuards();

        $this->withToken($token)
            ->getJson('/api/auth/me')
            ->assertUnauthorized();
    }

    public function test_usuario_desactivado_puede_invocar_logout_para_revocar_su_token(): void
    {
        $user = User::factory()->inactivo()->create();
        $token = $user->createToken('test_token')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/auth/logout')
            ->assertOk();

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }
}
