<?php

namespace Tests\Feature\Admin;

use App\Enums\UserCategory;
use App\Enums\UserType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Categoria do docente na tela de usuários: grava o que foi escolhido e nunca assume "permanente". */
class AdminUserCategoryTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create(['is_approved' => true]);
    }

    private function user(UserType $type, ?string $category = null): User
    {
        return User::factory()->create(['type' => $type, 'category' => $category, 'is_approved' => true]);
    }

    private function updateUser(User $user, array $data)
    {
        return $this->actingAs($this->admin)->putJson("/api/admin/users/{$user->id}", $data);
    }

    public function test_changing_to_professor_saves_the_chosen_category(): void
    {
        $user = $this->user(UserType::STUDENT);

        $this->updateUser($user, ['type' => 'professor', 'category' => 'colaborador'])
            ->assertOk()
            ->assertJsonPath('data.type', 'professor')
            ->assertJsonPath('data.category', 'colaborador');

        $this->assertDatabaseHas('users', ['id' => $user->id, 'category' => UserCategory::COLABORADOR->value]);
    }

    public function test_changing_to_professor_without_category_does_not_assume_permanente(): void
    {
        $user = $this->user(UserType::STUDENT);

        $this->updateUser($user, ['type' => 'professor'])
            ->assertOk()
            ->assertJsonPath('data.category', null);
    }

    public function test_editing_other_data_keeps_the_saved_category(): void
    {
        foreach ([null, 'visitante'] as $category) {
            $professor = $this->user(UserType::PROFESSOR, $category);

            $this->updateUser($professor, ['name' => 'Nome novo'])
                ->assertOk()
                ->assertJsonPath('data.name', 'Nome novo')
                ->assertJsonPath('data.category', $category);
        }
    }

    public function test_unknown_category_is_rejected(): void
    {
        $professor = $this->user(UserType::PROFESSOR, 'visitante');

        $this->updateUser($professor, ['category' => 'emérito'])->assertUnprocessable();

        $this->assertSame('visitante', $professor->refresh()->category);
    }
}
