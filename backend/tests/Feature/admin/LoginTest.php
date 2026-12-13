<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthControllerTest extends TestCase
{
    use DatabaseTransactions;

    public function test_login_successful_returns_token()
    {
        $password = 'secret123';
        $user = User::factory()->create([
            'email' => 'test+'.uniqid().'@example.com',
            'password' => Hash::make($password),
            'type' => 'manager',
        ]);
        $response = $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => $password,
        ]);

        $response->assertStatus(200)
            ->assertJsonStructure(['token'])
            ->assertJson(fn ($json) => $json->whereType('token', 'string')->etc()
            );
    }

    public function test_login_fails_with_invalid_credentials()
    {
        $user = User::factory()->create([
            'password' => Hash::make('right_password'),
            'type' => 'manager',
        ]);

        $response = $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'wrong_password',
        ]);

        $response->assertStatus(401);
    }

    public function test_logout_revokes_the_bearer_token()
    {
        $user = User::factory()->create(['type' => 'manager']);
        $token = $user->createToken('login');

        $this->withToken($token->plainTextToken)
            ->postJson('/api/logout')
            ->assertNoContent();

        $this->assertModelMissing($token->accessToken);

        // O guard guarda o usuário já resolvido entre requisições do mesmo teste.
        $this->app['auth']->forgetGuards();

        $this->withToken($token->plainTextToken)
            ->getJson('/api/user')
            ->assertUnauthorized();
    }

    // Front e API no mesmo domínio: o login do Fortify também abre sessão, e o Sanctum
    // autentica primeiro pela sessão. O logout precisa revogar o token e encerrar a sessão.
    public function test_logout_with_session_cookie_revokes_token_and_ends_session()
    {
        $user = User::factory()->create(['type' => 'manager']);
        $token = $user->createToken('login');

        $this->actingAs($user, 'web')
            ->withHeader('Referer', 'http://localhost')
            ->withToken($token->plainTextToken)
            ->postJson('/api/logout')
            ->assertNoContent();

        $this->assertModelMissing($token->accessToken);
        $this->assertGuest('web');
    }
}
