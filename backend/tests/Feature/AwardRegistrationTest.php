<?php

namespace Tests\Feature;

use App\Models\AwardCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Cadastro de prêmio pelo portal (docs/spec-premios.md, RF-01).
 */
class AwardRegistrationTest extends TestCase
{
    use RefreshDatabase;

    private function student(array $attributes = []): User
    {
        return User::factory()->create(['type' => 'student', 'is_approved' => true, ...$attributes]);
    }

    private function professor(array $attributes = []): User
    {
        return User::factory()->create(['type' => 'professor', 'is_approved' => true, ...$attributes]);
    }

    private function payload(array $winners, array $overrides = []): array
    {
        return array_merge([
            'title' => 'Best Paper – SBES 2024',
            'winners' => $winners,
            'year' => 2024,
            'scope' => 'national',
            'award_category_id' => AwardCategory::where('name', 'Best paper')->value('id'),
            'description' => 'Melhor artigo do Simpósio Brasileiro de Engenharia de Software.',
        ], $overrides);
    }

    private function linked(User $user): array
    {
        return ['user_id' => $user->id, 'name' => $user->name, 'recipient_type' => $user->type->value];
    }

    public function test_ca01_student_registers_one_award_shared_with_advisor(): void
    {
        $student = $this->student(['name' => 'Ana Souza']);
        $advisor = $this->professor(['name' => 'Carla Mendes']);

        $response = $this->actingAs($student)
            ->postJson('/api/portal/awards', $this->payload([$this->linked($student), $this->linked($advisor)]))
            ->assertCreated()
            ->assertJsonPath('data.title', 'Best Paper – SBES 2024')
            ->assertJsonPath('data.source', 'manual')
            ->assertJsonPath('data.submitted_by.id', $student->id)
            ->assertJsonCount(2, 'data.winners');

        $awardId = $response->json('data.id');

        // O mesmo registro aparece para os dois envolvidos.
        $this->actingAs($advisor)->getJson('/api/portal/awards')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $awardId);
        $this->actingAs($student)->getJson('/api/portal/awards')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $awardId);
    }

    public function test_ca02_title_is_required_for_non_admin(): void
    {
        $student = $this->student();

        $this->actingAs($student)
            ->postJson('/api/portal/awards', $this->payload([$this->linked($student)], ['title' => '']))
            ->assertStatus(422);

        $this->assertDatabaseCount('awards', 0);
    }

    public function test_ca02_repeated_person_in_winners_is_rejected(): void
    {
        $student = $this->student();

        $this->actingAs($student)
            ->postJson('/api/portal/awards', $this->payload([$this->linked($student), $this->linked($student)]))
            ->assertStatus(422);

        $this->actingAs($student)
            ->postJson('/api/portal/awards', $this->payload([
                $this->linked($student),
                ['name' => 'Pessoa Externa', 'recipient_type' => 'staff'],
                ['name' => ' pessoa  externa ', 'recipient_type' => 'staff'],
            ]))
            ->assertStatus(422);

        $this->assertDatabaseCount('awards', 0);
    }

    public function test_ca02_unknown_linked_account_is_rejected(): void
    {
        $student = $this->student();

        $this->actingAs($student)
            ->postJson('/api/portal/awards', $this->payload([
                $this->linked($student),
                ['user_id' => 999999, 'name' => 'Fantasma', 'recipient_type' => 'student'],
            ]))
            ->assertStatus(422);

        $this->assertDatabaseCount('awards', 0);
    }

    public function test_ca03_guest_and_unapproved_professor_cannot_register(): void
    {
        $this->postJson('/api/portal/awards', [])->assertUnauthorized();

        $pending = $this->professor(['is_approved' => false]);
        $this->actingAs($pending)
            ->postJson('/api/portal/awards', $this->payload([$this->linked($pending)]))
            ->assertForbidden();

        $this->assertDatabaseCount('awards', 0);
    }

    public function test_ca04_non_admin_must_be_among_linked_winners(): void
    {
        $student = $this->student();
        $colleague = $this->student();

        $this->actingAs($student)
            ->postJson('/api/portal/awards', $this->payload([$this->linked($colleague)]))
            ->assertStatus(422);

        // Só o nome igual, sem vínculo, também não conta.
        $this->actingAs($student)
            ->postJson('/api/portal/awards', $this->payload([['name' => $student->name, 'recipient_type' => 'student']]))
            ->assertStatus(422);

        $this->assertDatabaseCount('awards', 0);
    }

    public function test_ca05_admin_registers_on_behalf_of_others_without_title(): void
    {
        $admin = User::factory()->admin()->create(['type' => 'professor', 'is_approved' => true]);
        $student = $this->student();

        $this->actingAs($admin)
            ->postJson('/api/portal/awards', $this->payload([$this->linked($student)], ['title' => null]))
            ->assertCreated()
            ->assertJsonPath('data.title', null);
    }

    public function test_ca06_linked_winner_is_the_chosen_account_even_with_homonyms(): void
    {
        $student = $this->student();
        $this->professor(['name' => 'Nome Repetido']);
        $chosen = $this->professor(['name' => 'Nome Repetido']);

        $this->actingAs($student)
            ->postJson('/api/portal/awards', $this->payload([$this->linked($student), $this->linked($chosen)]))
            ->assertCreated()
            ->assertJsonPath('data.winners.1.user_id', $chosen->id);
    }

    public function test_ca07_winner_without_account_is_accepted_unlinked(): void
    {
        $student = $this->student();

        $this->actingAs($student)
            ->postJson('/api/portal/awards', $this->payload([
                $this->linked($student),
                ['name' => 'Pesquisador Externo', 'recipient_type' => 'staff'],
            ]))
            ->assertCreated()
            ->assertJsonPath('data.winners.1.user_id', null)
            ->assertJsonPath('data.winners.1.name', 'Pesquisador Externo');
    }

    public function test_ca06_linked_winner_takes_the_type_from_the_account(): void
    {
        $student = $this->student(['name' => 'Ana Souza']);
        $winner = array_merge($this->linked($student), ['recipient_type' => 'staff']);

        $this->actingAs($student)->postJson('/api/portal/awards', $this->payload([$winner]))
            ->assertCreated()
            ->assertJsonPath('data.winners.0.recipient_type', 'student');
    }
}
