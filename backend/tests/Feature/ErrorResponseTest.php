<?php

namespace Tests\Feature;

use App\Exceptions\Handler;
use App\Exceptions\UserFacingException;
use App\Models\Area;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

/**
 * O Handler só repassa a mensagem de UserFacingException; de qualquer outra exceção,
 * devolve uma mensagem genérica no status certo, sem o texto técnico.
 */
class ErrorResponseTest extends TestCase
{
    use RefreshDatabase;

    private function route(string $uri, \Closure $action): string
    {
        Route::get("/api/__test/{$uri}", $action);

        return "/api/__test/{$uri}";
    }

    public function test_unexpected_error_returns_the_generic_message_without_the_technical_text(): void
    {
        $uri = $this->route('boom', fn () => throw new RuntimeException("SQLSTATE[42S02]: Table 'db.secret' doesn't exist"));

        $response = $this->getJson($uri)
            ->assertStatus(500)
            ->assertJsonPath('error', Handler::INTERNAL_ERROR_MESSAGE)
            ->assertJsonPath('errors.0.description', Handler::INTERNAL_ERROR_MESSAGE);

        $this->assertStringNotContainsString('secret', $response->getContent());
    }

    public function test_user_facing_exception_keeps_its_message_and_status(): void
    {
        $uri = $this->route('conflict', fn () => throw new UserFacingException('Já existe.', 409));

        $this->getJson($uri)->assertStatus(409)->assertExactJson(['errors' => [['description' => 'Já existe.']]]);
    }

    public function test_http_exceptions_keep_status_and_headers_with_a_portuguese_message(): void
    {
        $uri = $this->route('throttled', fn () => throw new ThrottleRequestsException('Too Many Attempts.', null, ['Retry-After' => 30]));

        $this->getJson($uri)
            ->assertStatus(429)
            ->assertHeader('Retry-After', '30')
            ->assertJsonPath('errors.0.description', 'Muitas tentativas. Aguarde um pouco e tente novamente.');
    }

    public function test_authorization_failure_is_403_not_500(): void
    {
        $uri = $this->route('denied', fn () => throw new AuthorizationException('This action is unauthorized.'));

        $this->getJson($uri)->assertForbidden()->assertJsonPath('errors.0.description', 'Não autorizado');
    }

    public function test_wrong_method_is_405_without_the_route_in_the_message(): void
    {
        $response = $this->postJson('/api/public/awards', [])->assertStatus(405);

        $this->assertStringNotContainsString('api/public', $response->getContent());
    }

    public function test_area_with_users_cannot_be_deleted_and_says_why(): void
    {
        $area = Area::create(['area' => 'Redes de Computadores']);
        User::factory()->create(['area_id' => $area->id]);

        $this->actingAs(User::factory()->admin()->create())
            ->deleteJson("/api/admin/areas/{$area->id}")
            ->assertStatus(409)
            ->assertJsonPath('errors.0.description', 'Não é possível excluir a área: há usuários cadastrados nela.');
    }
}
